"""Avisos. Si hay webhook de Slack, se manda ahí; siempre queda en el log de Cloud Run."""
from __future__ import annotations

import logging

import httpx

from .config import Settings

log = logging.getLogger(__name__)


def notify(cfg: Settings, text: str) -> None:
    log.info("AVISO\n%s", text)
    if not cfg.slack_webhook_url:
        return
    try:
        httpx.post(cfg.slack_webhook_url, json={"text": text}, timeout=15).raise_for_status()
    except httpx.HTTPError as err:  # un aviso fallido no tumba el pipeline
        log.warning("No se pudo avisar por Slack: %s", err)
