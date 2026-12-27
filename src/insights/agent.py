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

# USD por millón de tokens: entrada, salida, escritura de caché (5 min), lectura de caché.
# Fuente: platform.claude.com/docs/en/about-claude/pricing (dic 2026). Revisar si cambian.
PRICES: dict[str, tuple[float, float, float, float]] = {
    "claude-opus-5-5": (4.0, 20.0, 5.0, 0.20),
    "claude-sonnet-5-5": (2.0, 10.0, 2.5, 0.20),
}
SEARCH_USD = 0.01  # 10 USD por cada 1.000 búsquedas web


class Usage:
    """Acumula consumo y coste estimado de todas las llamadas del proceso."""

    def __init__(self) -> None:
        self.rows: dict[str, dict[str, float]] = {}

    def add(self, label: str, model: str, u: Any) -> None:
        r = self.rows.setdefault(label, {"in": 0, "out": 0, "cache_w": 0, "cache_r": 0, "searches": 0, "usd": 0.0})
        cin = getattr(u, "input_tokens", 0) or 0
        cout = getattr(u, "output_tokens", 0) or 0
        cw = getattr(u, "cache_creation_input_tokens", 0) or 0
        cr = getattr(u, "cache_read_input_tokens", 0) or 0
        stu = getattr(u, "server_tool_use", None)
        searches = (getattr(stu, "web_search_requests", 0) or 0) if stu else 0
        p_in, p_out, p_w, p_r = PRICES.get(model, PRICES["claude-opus-5-5"])
        r["in"] += cin
        r["out"] += cout
        r["cache_w"] += cw
        r["cache_r"] += cr
        r["searches"] += searches
        r["usd"] += (cin * p_in + cout * p_out + cw * p_w + cr * p_r) / 1e6 + searches * SEARCH_USD

    def total(self) -> float:
        return sum(r["usd"] for r in self.rows.values())

    def report(self) -> str:
        lines = [
            f"{k}: {v['usd']:.2f} USD · entrada {int(v['in']):,} · caché leída {int(v['cache_r']):,} · "
            f"caché escrita {int(v['cache_w']):,} · salida {int(v['out']):,} · búsquedas {int(v['searches'])}"
            for k, v in self.rows.items()
        ]
        return "\n".join(lines + [f"TOTAL estimado: {self.total():.2f} USD"])


USAGE = Usage()


def _with_cache_breakpoint(messages: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Copia de la conversación con un único punto de caché al final.

    Cada turno reenvía toda la conversación (incluidas las páginas leídas). Con
    el punto de caché al final, lo ya visto se cobra como lectura de caché
    (5% del precio de entrada) en lugar de como entrada nueva.
    """
    out = [dict(m) for m in messages]
    last = out[-1]
    content = last["content"]
    if isinstance(content, str):
        content = [{"type": "text", "text": content}]
    content = [dict(b) for b in content]
    for b in reversed(content):
        if b.get("type") in ("text", "tool_result", "tool_use"):
            b["cache_control"] = {"type": "ephemeral"}
            break
    last["content"] = content
    return out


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
    label: str = "agente",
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
            system=[{"type": "text", "text": system, "cache_control": {"type": "ephemeral"}}],
            tools=tools,
            messages=_with_cache_breakpoint(messages),
            betas=[cfg.web_fetch_beta] if web else [],
        )
        USAGE.add(label, model, resp.usage)
        messages.append({"role": "assistant", "content": [b.model_dump(exclude_none=True) for b in resp.content]})
        log.info(
            "%s · turno %s · stop=%s · in=%s caché=%s out=%s",
            label, turn, resp.stop_reason, resp.usage.input_tokens,
            getattr(resp.usage, "cache_read_input_tokens", 0), resp.usage.output_tokens,
        )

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
