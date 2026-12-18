"""Bucle de agente mínimo sobre la API de Claude.

Cada agente recibe herramientas de servidor (búsqueda y lectura web, que
ejecuta la propia API) y una herramienta `submit` cuyo esquema es el modelo
Pydantic de salida. El agente termina cuando llama a `submit` con datos que
validan; si no validan, se le devuelven los errores para que corrija.
"""
from __future__ import annotations

import json
import logging
from importlib import resources
from typing import Any, TypeVar

import anthropic
from pydantic import BaseModel, ValidationError

from .config import Settings

log = logging.getLogger(__name__)
T = TypeVar("T", bound=BaseModel)


def prompt(name: str) -> str:
    return resources.files("insights").joinpath(f"prompts/{name}.md").read_text(encoding="utf-8")


def inline_schema(model: type[BaseModel]) -> dict[str, Any]:
    """Esquema JSON sin $ref, para usarlo como input_schema de una herramienta."""
    schema = model.model_json_schema()
    defs = schema.pop("$defs", {})

    def resolve(node: Any) -> Any:
        if isinstance(node, dict):
            if "$ref" in node:
                return resolve(defs[node["$ref"].split("/")[-1]])
            return {k: resolve(v) for k, v in node.items()}
        if isinstance(node, list):
            return [resolve(v) for v in node]
        return node

    return resolve(schema)


def web_tools(cfg: Settings, search: bool = True, fetch: bool = True) -> list[dict[str, Any]]:
    tools: list[dict[str, Any]] = []
    if search:
        tools.append({"type": cfg.web_search_tool, "name": "web_search", "max_uses": cfg.max_searches})
    if fetch:
        tools.append({"type": cfg.web_fetch_tool, "name": "web_fetch", "max_uses": cfg.max_fetches, "citations": {"enabled": True}})
    return tools


def run(
    cfg: Settings,
    *,
    model: str,
    system: str,
    user: str,
    output: type[T],
    web: bool = True,
    max_turns: int = 60,
    max_tokens: int = 16000,
) -> T:
    client = anthropic.Anthropic(api_key=cfg.anthropic_api_key)
    submit = {
        "name": "submit",
        "description": "Entrega el resultado final. Llámala una sola vez, cuando hayas terminado.",
        "input_schema": inline_schema(output),
    }
    tools = (web_tools(cfg) if web else []) + [submit]
    messages: list[dict[str, Any]] = [{"role": "user", "content": user}]
    retries = 0

    for turn in range(max_turns):
        resp = client.beta.messages.create(
            model=model,
            max_tokens=max_tokens,
            system=system,
            tools=tools,
            messages=messages,
            betas=[cfg.web_fetch_beta] if web else [],
        )
        messages.append({"role": "assistant", "content": resp.content})
        log.info("turno %s · stop=%s · in=%s out=%s", turn, resp.stop_reason, resp.usage.input_tokens, resp.usage.output_tokens)

        if resp.stop_reason == "pause_turn":  # la API corta turnos largos de herramientas de servidor
            continue

        calls = [b for b in resp.content if b.type == "tool_use" and b.name == "submit"]
        if not calls:
            messages.append({"role": "user", "content": "Cuando termines, entrega el resultado con la herramienta submit."})
            continue

        call = calls[0]
        try:
            return output.model_validate(call.input)
        except ValidationError as err:
            retries += 1
            if retries > 3:
                raise
            messages.append(
                {
                    "role": "user",
                    "content": [
                        {
                            "type": "tool_result",
                            "tool_use_id": call.id,
                            "is_error": True,
                            "content": "El resultado no valida. Corrige y vuelve a llamar a submit:\n"
                            + json.dumps(err.errors(include_url=False), ensure_ascii=False, default=str),
                        }
                    ],
                }
            )
    raise RuntimeError(f"El agente no entregó resultado en {max_turns} turnos")
