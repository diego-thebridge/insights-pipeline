"""Job de investigación: investigador → cálculos → editor → revisor → Notion (Draft).

Corre cada lunes desde Cloud Scheduler; el propio job decide si toca ciclo
(cada 14 días). Nunca publica: deja el ciclo en Draft para revisión humana.
"""
from __future__ import annotations

import json
import logging
import time
from datetime import date, timedelta
from zoneinfo import ZoneInfo
from datetime import datetime

from . import agent, calc, style
from .config import Settings
from .models import Cycle, EditorialDraft, Metric, ResearchResult, Review
from .notify import notify
from .notion import Notion, bullet, heading, para

log = logging.getLogger(__name__)


def _today(cfg: Settings) -> date:
    return datetime.now(ZoneInfo(cfg.timezone)).date()


def _dump(obj) -> str:
    return json.dumps(obj, ensure_ascii=False, indent=1, default=str)


def run_research(cfg: Settings, *, force: bool = False, dry_run: bool = False) -> None:
    started = time.monotonic()
    today = _today(cfg)
    notion = Notion(cfg)

    # ---------------------------------------------------------- 0. ¿toca ciclo?
    rows = notion.cycles()
    dates = [d for d in (notion.cycle_date(r) for r in rows) if d]
    last = max(dates, default=None)
    if last == today:
        log.info("Ya existe un ciclo con fecha %s; no se duplica.", today)
        return
    if not force and not calc.cycle_due(last, today, cfg.cycle_min_days):
        log.info("Sin ciclo: el último fue hace %s días.", (today - last).days)
        return

    previous = None
    prev_row = next((r for r in rows if notion.cycle_date(r) == last), None)
    if prev_row:
        try:
            previous = notion.read_cycle_text(prev_row)
        except Exception as err:  # ciclos antiguos pueden no cumplir las reglas nuevas
            log.warning("No se pudo leer el ciclo anterior (%s): %s", last, err)
    pub_ids = notion.publication_ids_by_uid()
    metrics = notion.metrics()
    overdue = [m for m in metrics if calc.is_overdue(m, today)]

    # ---------------------------------------------------------- 1. investigador
    window_start = today - timedelta(days=cfg.lookback_days if last else 30)
    research: ResearchResult = agent.run(
        cfg,
        model=cfg.model_research,
        system=agent.prompt("researcher") + "\n\n" + agent.prompt("sources"),
        user=(
            f"Hoy es {today}. Ventana de búsqueda: {window_start} a {today}.\n\n"
            f"UID ya en la librería (no repetir):\n{_dump(sorted(pub_ids))}\n\n"
            f"Series del dashboard:\n{_dump([m.model_dump(exclude={'notion_id'}) for m in metrics])}\n\n"
            f"Series atrasadas que hay que perseguir:\n{_dump([m.name for m in overdue])}"
        ),
        output=ResearchResult,
        label="investigador",
    )
    new_pubs = [p for p in research.publications if p.uid not in pub_ids and p.tier in ("A", "B")]

    # ---------------------------------------------------------- 2. cálculos (sin LLM)
    by_name = {m.name: m for m in metrics}
    updated: list[Metric] = []
    unknown_series: list[str] = []
    for reading in research.metric_readings:
        m = by_name.get(reading.metric)
        if not m:
            unknown_series.append(reading.metric)
            continue
        new = calc.apply_reading(m, reading)
        if new:
            by_name[m.name] = new
            updated.append(new)
    metrics_now = sorted(by_name.values(), key=lambda m: m.order)
    still_overdue = [m.name for m in metrics_now if calc.is_overdue(m, today)]

    # ---------------------------------------------------------- 3. editor
    editor_input = (
        f"Fecha del ciclo: {today}.\n\n"
        f"Publicaciones nuevas del ciclo:\n{_dump([p.model_dump() for p in new_pubs])}\n\n"
        f"Dashboard actualizado (con las lecturas de este ciclo):\n"
        f"{_dump([m.model_dump(exclude={'notion_id'}) for m in metrics_now])}\n\n"
        f"Ciclo anterior ({last}):\n{_dump(previous)}\n\n"
        f"Notas del investigador: {research.notes}"
    )
    system_editor = agent.prompt("editor") + "\n\n" + agent.prompt("voice")
    draft: EditorialDraft = agent.run(
        cfg, model=cfg.model_editor, system=system_editor, user=editor_input, output=EditorialDraft, web=False, label="editor"
    )

    # ---------------------------------------------------------- 4. revisión (código + revisor independiente)
    def review(d: EditorialDraft) -> Review:
        r: Review = agent.run(
            cfg,
            model=cfg.model_reviewer,
            system=agent.prompt("reviewer") + "\n\n" + agent.prompt("voice"),
            user=(
                f"Contenido a revisar:\n{_dump(d.model_dump())}\n\n"
                f"Material del investigador:\n{_dump([p.model_dump() for p in new_pubs])}\n\n"
                f"Dashboard (cada serie con su fuente y fecha; una cifra que coincide con una serie cuenta como citada):\n"
                f"{_dump([m.model_dump(exclude={'notion_id'}) for m in metrics_now])}"
            ),
            output=Review,
            label="revisor",
        )
        r.issues = style.lint(d) + r.issues
        return r

    rev = review(draft)
    for round_ in range(2):  # como mucho dos rondas de corrección
        # La primera ronda se hace si hay cualquier incidencia (también avisos);
        # la segunda, solo si quedan errores.
        if not rev.issues or (round_ > 0 and not rev.blocking and rev.figures_verified):
            break
        draft = agent.run(
            cfg,
            model=cfg.model_editor,
            system=system_editor,
            user=editor_input + f"\n\nTu borrador:\n{_dump(draft.model_dump())}\n\nRevisión, corrige estos puntos:\n{_dump([i.model_dump() for i in rev.issues])}",
            output=EditorialDraft,
            web=False,
            label="editor",
        )
        rev = review(draft)

    cited = sorted({f.publication_uid for f in draft.findings if f.publication_uid} | {p.uid for p in new_pubs})
    cycle = Cycle(cycle_date=today, editorial=draft, publications_cited=cited, publications_added=len(new_pubs))

    if dry_run:
        print(_dump({"cycle": cycle.model_dump(), "review": rev.model_dump(), "metrics_updated": [m.name for m in updated]}))
        print("\nCoste estimado del ciclo\n" + agent.USAGE.report())
        return

    # ---------------------------------------------------------- 5. Notion
    for pub in new_pubs:
        pub_ids[pub.uid] = notion.write_publication(pub, today)
    for m in updated:
        notion.write_metric(m)

    report = [heading("Revisión automática")]
    report.append(para(f"Cifras verificadas por el revisor: {'sí' if rev.figures_verified else 'NO'}"))
    report += [bullet(f"[{i.severity}] {i.field}: {i.message}" + (f" → {i.suggestion}" if i.suggestion else "")) for i in rev.issues] or [para("Sin incidencias.")]
    report += [heading("Dashboard"), para(f"Series actualizadas: {', '.join(m.name for m in updated) or 'ninguna'}")]
    report.append(para(f"Atrasadas al acabar: {', '.join(still_overdue) or 'ninguna'}"))
    if research.overdue_not_released:
        report.append(para(f"Sin nueva edición publicada todavía: {', '.join(research.overdue_not_released)}"))
    if unknown_series:
        report.append(para(f"Lecturas descartadas por serie desconocida: {', '.join(unknown_series)}"))
    page_id = notion.write_cycle(cycle, pub_ids, report)

    # ---------------------------------------------------------- 6. aviso
    url = f"https://www.notion.so/{page_id.replace('-', '')}"
    state = "listo para revisar" if not rev.blocking and rev.figures_verified else "con problemas que revisar"
    notify(
        cfg,
        "\n".join(
            [
                f"Insights · ciclo {today} {state}: {url}",
                f"Titular: {draft.headline_text}",
                f"Publicaciones nuevas: {len(new_pubs)} · series del dashboard actualizadas: {len(updated)}",
                f"Atrasadas: {len(overdue)} al empezar, {len(still_overdue)} al acabar"
                + (f" ({', '.join(still_overdue)})" if still_overdue else ""),
                f"Incidencias: {len(rev.blocking)} errores, {len(rev.issues) - len(rev.blocking)} avisos",
                "Para publicar: pon Status = Approved en Notion.",
                f"Duración: {round((time.monotonic() - started) / 60, 1)} min · coste estimado: {agent.USAGE.total():.2f} USD",
            ]
        ),
    )
