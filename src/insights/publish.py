"""Job de publicación: ciclo Approved en Notion → JSON en Cloud Storage → aviso a WordPress.

Corre cada hora. Si no hay nada aprobado, termina sin hacer nada. Lee de
Notion lo que hay en ese momento, así que cualquier corrección que hayas hecho
a mano durante la revisión es lo que se publica.
"""
from __future__ import annotations

import json
import logging
from datetime import date, datetime, timezone
from zoneinfo import ZoneInfo

import httpx

from . import calc, style
from .config import Settings
from .models import (
    Cycle,
    CycleIndex,
    CycleIndexEntry,
    Metric,
    PublicCycle,
    PublicMetric,
    PublicPublication,
    Snapshot,
)
from .notify import notify
from .notion import Notion, dt, msel, plain, sel

log = logging.getLogger(__name__)


def build_snapshot(cycle: Cycle, issue: int, metrics: list[Metric], pubs: list[PublicPublication], today: date) -> Snapshot:
    e = cycle.editorial
    return Snapshot(
        generated_at=datetime.now(timezone.utc),
        cycle=PublicCycle(
            cycle_date=cycle.cycle_date,
            issue=issue,
            thesis_headline=e.thesis_headline,
            hero_note=e.hero_note,
            digest_summary=e.digest_summary,
            most_important_delta=e.most_important_delta,
            vectors_covered=e.vectors_covered,
            findings=[f.model_copy(update={"notion_id": None}) for f in e.findings],
            live_readout=e.live_readout,
            callout=e.callout,
            publications_cited=cycle.publications_cited,
            publications_new=sorted(p.uid for p in pubs if p.discovery_date == cycle.cycle_date),
            publications_total=len(pubs),
        ),
        metrics=[
            PublicMetric(**m.model_dump(exclude={"notion_id", "order", "status"}), overdue=calc.is_overdue(m, today))
            for m in metrics
            if m.status == "Active"
        ],
        publications=sorted(pubs, key=lambda p: p.publication_date, reverse=True),
    )


def _publisher(selected: str | None, title: str) -> str:
    """Las filas antiguas del tracker usan «Other»; en ese caso el publisher va al principio del título."""
    if selected and selected != "Other":
        return selected
    for sep in (" — ", " - ", ": "):
        if sep in title:
            return title.split(sep, 1)[0].strip()
    return selected or ""


def _public_publications(notion: Notion) -> list[PublicPublication]:
    out = []
    for row in notion.publications():
        p = row["properties"]
        url = p["URL"]["url"]
        pub_date = dt(p["Publication Date"])
        tier = sel(p["Tier"])
        if not (url and pub_date and tier):
            continue  # filas incompletas no salen a la web
        out.append(
            PublicPublication(
                uid=plain(p["UID"]),
                title=plain(p["Title"]),
                publisher=_publisher(sel(p["Publisher"]), plain(p["Title"])),
                url=url,
                publication_date=pub_date,
                tier=tier,
                type=sel(p["Type"]) or "Report",
                vectors=msel(p["Vector"]),
                country_scope=msel(p["Country Scope"]),
                abstract=plain(p["Abstract"]),
                discovery_date=dt(p["Discovery Date"]),
                pdf_url=p["PDF URL"]["url"],
            )
        )
    return out


class Storage:
    def __init__(self, cfg: Settings):
        from google.cloud import storage  # import tardío: los tests no lo necesitan

        self.bucket = storage.Client().bucket(cfg.gcs_bucket)
        self.prefix = cfg.data_prefix

    def put(self, name: str, payload: str, max_age: int) -> None:
        blob = self.bucket.blob(f"{self.prefix}/{name}")
        blob.cache_control = f"public, max-age={max_age}"
        blob.upload_from_string(payload, content_type="application/json; charset=utf-8")


def run_publish(cfg: Settings, *, dry_run: bool = False) -> None:
    notion = Notion(cfg)
    rows = notion.cycles()
    approved = [r for r in rows if sel(r["properties"]["Status"]) == "Approved"]
    if not approved:
        log.info("Nada aprobado; sin cambios.")
        return
    row = approved[0]  # el más reciente
    cycle = notion.read_cycle(row)  # valida: 3 hallazgos, titular ≤ 12 palabras, orden de vectores

    blocking = [i for i in style.lint(cycle.editorial) if i.severity == "error"]
    if blocking:
        # La persona ya ha aprobado: avisamos pero no bloqueamos por estilo.
        log.warning("Publicando con avisos de estilo: %s", [i.message for i in blocking])

    today = datetime.now(ZoneInfo(cfg.timezone)).date()
    published_rows = [r for r in rows if sel(r["properties"]["Status"]) in ("Published", "Superseded")]
    all_dates = [notion.cycle_date(r) for r in published_rows + [row]]
    issue = calc.issue_number([d for d in all_dates if d], cycle.cycle_date)

    snap = build_snapshot(cycle, issue, notion.metrics(), _public_publications(notion), today)
    payload = snap.model_dump_json(indent=None)

    index_entries = [
        CycleIndexEntry(
            cycle_date=d,
            issue=calc.issue_number([x for x in all_dates if x], d),
            headline=plain(r["properties"]["Thesis Headline"]),
            path=f"cycles/{d.isoformat()}.json",
        )
        for r in published_rows + [row]
        if (d := notion.cycle_date(r))
    ]
    index = CycleIndex(
        generated_at=snap.generated_at,
        latest=f"cycles/{cycle.cycle_date.isoformat()}.json",
        cycles=sorted(index_entries, key=lambda e: e.cycle_date, reverse=True),
    )

    if dry_run:
        print(payload)
        return

    store = Storage(cfg)
    store.put(f"cycles/{cycle.cycle_date.isoformat()}.json", payload, max_age=86400)
    store.put("latest.json", payload, max_age=300)
    store.put("metrics.json", json.dumps([m.model_dump(mode="json") for m in snap.metrics], ensure_ascii=False), max_age=300)
    store.put("publications.json", json.dumps([p.model_dump(mode="json") for p in snap.publications], ensure_ascii=False), max_age=300)
    store.put("index.json", index.model_dump_json(), max_age=300)

    for r in rows:
        if sel(r["properties"]["Status"]) == "Published":
            notion.set_status(r["id"], "Superseded")
    notion.set_status(row["id"], "Published")

    wp = "sin aviso a WordPress (falta configuración)"
    if cfg.wp_revalidate_url:
        try:
            httpx.post(cfg.wp_revalidate_url, headers={"X-TBI-Secret": cfg.wp_revalidate_secret}, timeout=30).raise_for_status()
            wp = "WordPress actualizado"
        except httpx.HTTPError as err:
            wp = f"WordPress NO se pudo refrescar ({err}); se actualizará solo al caducar su caché"

    notify(cfg, f"Insights · ciclo {cycle.cycle_date} publicado (quincena {issue}). {wp}.")
