"""Configuración leída de variables de entorno (Secret Manager en Cloud Run)."""
from __future__ import annotations

import os
from dataclasses import dataclass, field


def _env(name: str, default: str | None = None, required: bool = False) -> str:
    value = os.environ.get(name, default)
    if required and not value:
        raise RuntimeError(f"Falta la variable de entorno {name}")
    return value or ""


@dataclass(frozen=True)
class NotionIds:
    # Data sources (API de Notion 2025-09-03). Son las cuatro bases que ya existen.
    cycles: str = "954ea1e7-ce59-4ab5-9bfa-db73a9f01727"        # Biweekly Reports
    findings: str = "35300db2-b49e-81ab-bc67-000b03f9a464"      # Findings
    publications: str = "b3ae094d-80ca-4708-a5ce-726571fb946b"  # Tech Labor Market Publications
    metrics: str = "39100db2-b49e-81ef-bde6-000b1ee30658"       # Living Dashboard Metrics


@dataclass(frozen=True)
class Settings:
    anthropic_api_key: str = field(default_factory=lambda: _env("ANTHROPIC_API_KEY"))
    notion_token: str = field(default_factory=lambda: _env("NOTION_TOKEN"))
    notion: NotionIds = field(default_factory=NotionIds)

    # Modelos: el investigador y el editor necesitan el mejor; el revisor también,
    # porque es el que para las cifras mal citadas.
    model_research: str = field(default_factory=lambda: _env("MODEL_RESEARCH", "claude-opus-5-5"))
    model_editor: str = field(default_factory=lambda: _env("MODEL_EDITOR", "claude-opus-5-5"))
    model_reviewer: str = field(default_factory=lambda: _env("MODEL_REVIEWER", "claude-opus-5-5"))

    # Versiones de las herramientas de servidor de la API (búsqueda y lectura web).
    # Se dejan configurables para actualizarlas sin tocar código.
    web_search_tool: str = field(default_factory=lambda: _env("WEB_SEARCH_TOOL", "web_search_20250305"))
    web_fetch_tool: str = field(default_factory=lambda: _env("WEB_FETCH_TOOL", "web_fetch_20250910"))
    web_fetch_beta: str = field(default_factory=lambda: _env("WEB_FETCH_BETA", "web-fetch-2025-09-10"))
    max_searches: int = field(default_factory=lambda: int(_env("MAX_SEARCHES", "40")))
    max_fetches: int = field(default_factory=lambda: int(_env("MAX_FETCHES", "40")))

    # Cadencia
    cycle_min_days: int = field(default_factory=lambda: int(_env("CYCLE_MIN_DAYS", "13")))
    lookback_days: int = field(default_factory=lambda: int(_env("LOOKBACK_DAYS", "15")))

    # Publicación
    gcs_bucket: str = field(default_factory=lambda: _env("GCS_BUCKET"))
    data_prefix: str = field(default_factory=lambda: _env("DATA_PREFIX", "v1"))
    wp_revalidate_url: str = field(default_factory=lambda: _env("WP_REVALIDATE_URL"))
    wp_revalidate_secret: str = field(default_factory=lambda: _env("WP_REVALIDATE_SECRET"))

    # Avisos (opcional): webhook entrante de Slack
    slack_webhook_url: str = field(default_factory=lambda: _env("SLACK_WEBHOOK_URL"))

    timezone: str = field(default_factory=lambda: _env("TZ_NAME", "Europe/Madrid"))


def settings() -> Settings:
    return Settings()
