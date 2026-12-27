"""Acceso a Notion con la API REST (versión 2025-09-03, data sources).

Notion es el sitio de revisión y el histórico. Los nombres de propiedades son
los de las bases actuales; si alguien renombra una columna, falla aquí y no en
la web.
"""
from __future__ import annotations

import time
from datetime import date
from typing import Any, Iterable

import httpx

from .config import Settings
from .models import (
    Callout,
    Cycle,
    EditorialDraft,
    Finding,
    LiveReadout,
    Metric,
    Publication,
    Span,
)

API = "https://api.notion.com/v1"
VERSION = "2025-09-03"
CHUNK = 1900  # límite de 2000 caracteres por objeto de texto


# ---------------------------------------------------------------- helpers

def rich(text: str | None) -> list[dict[str, Any]]:
    text = text or ""
    return [{"type": "text", "text": {"content": text[i : i + CHUNK]}} for i in range(0, len(text), CHUNK)] or []


def rich_spans(spans: list[Span]) -> list[dict[str, Any]]:
    out = []
    for s in spans:
        out.append(
            {
                "type": "text",
                "text": {"content": s.text},
                "annotations": {"bold": s.emphasis == "accent", "underline": s.emphasis == "underline"},
            }
        )
    return out


def plain(prop: dict[str, Any] | None) -> str:
    if not prop:
        return ""
    items = prop.get(prop.get("type", ""), []) or []
    if isinstance(items, list):
        return "".join(i.get("plain_text", "") for i in items)
    return ""


def spans_from(prop: dict[str, Any] | None) -> list[Span]:
    if not prop:
        return []
    spans = []
    for i in prop.get(prop["type"], []):
        ann = i.get("annotations", {})
        emphasis = "accent" if ann.get("bold") else "underline" if ann.get("underline") else "none"
        spans.append(Span(text=i.get("plain_text", ""), emphasis=emphasis))
    return spans


def sel(prop: dict[str, Any] | None) -> str | None:
    v = (prop or {}).get("select")
    return v["name"] if v else None


def msel(prop: dict[str, Any] | None) -> list[str]:
    return [o["name"] for o in (prop or {}).get("multi_select", [])]


def rel(prop: dict[str, Any] | None) -> list[str]:
    return [r["id"] for r in (prop or {}).get("relation", [])]


def dt(prop: dict[str, Any] | None) -> date | None:
    v = (prop or {}).get("date")
    return date.fromisoformat(v["start"][:10]) if v and v.get("start") else None


def num(prop: dict[str, Any] | None) -> float | None:
    return (prop or {}).get("number")


# ---------------------------------------------------------------- cliente

class Notion:
    def __init__(self, cfg: Settings):
        if not cfg.notion_token:
            raise RuntimeError("NOTION_TOKEN está vacío. ¿Has hecho `set -a; source .env; set +a` en esta terminal?")
        self.cfg = cfg
        self.ids = cfg.notion
        self.http = httpx.Client(
            base_url=API,
            timeout=60,
            headers={
                "Authorization": f"Bearer {cfg.notion_token}",
                "Notion-Version": VERSION,
                "Content-Type": "application/json",
            },
        )

    def _call(self, method: str, path: str, **kw: Any) -> dict[str, Any]:
        for attempt in range(5):
            r = self.http.request(method, path, **kw)
            if r.status_code in (429, 500, 502, 503, 504):
                time.sleep(float(r.headers.get("Retry-After", 2 ** attempt)))
                continue
            if r.status_code in (401, 403, 404):
                raise RuntimeError(
                    f"Notion respondió {r.status_code} en {path}. "
                    + ("El token no es válido." if r.status_code == 401
                       else "La integración del token no tiene acceso a esta base: compártela con ella desde Notion (··· → Conexiones).")
                    + f" Detalle: {r.text[:300]}"
                )
            r.raise_for_status()
            return r.json()
        r.raise_for_status()
        return {}

    def query(self, data_source: str, filter: dict | None = None, sorts: list | None = None) -> Iterable[dict]:
        body: dict[str, Any] = {"page_size": 100}
        if filter:
            body["filter"] = filter
        if sorts:
            body["sorts"] = sorts
        while True:
            res = self._call("POST", f"/data_sources/{data_source}/query", json=body)
            yield from res["results"]
            if not res.get("has_more"):
                return
            body["start_cursor"] = res["next_cursor"]

    def page(self, page_id: str) -> dict[str, Any]:
        return self._call("GET", f"/pages/{page_id}")

    def create(self, data_source: str, properties: dict, children: list | None = None) -> str:
        body: dict[str, Any] = {"parent": {"type": "data_source_id", "data_source_id": data_source}, "properties": properties}
        if children:
            body["children"] = children[:100]
        return self._call("POST", "/pages", json=body)["id"]

    def update(self, page_id: str, properties: dict) -> None:
        self._call("PATCH", f"/pages/{page_id}", json={"properties": properties})

    def append(self, block_id: str, children: list) -> None:
        for i in range(0, len(children), 100):
            self._call("PATCH", f"/blocks/{block_id}/children", json={"children": children[i : i + 100]})

    # ------------------------------------------------------------ ciclos

    def cycles(self) -> list[dict]:
        """Todas las filas del Biweekly. 'Cycle Date' es el título (texto ISO)."""
        rows = list(self.query(self.ids.cycles))
        return sorted(rows, key=lambda p: plain(p["properties"]["Cycle Date"]), reverse=True)

    @staticmethod
    def cycle_date(row: dict) -> date | None:
        try:
            return date.fromisoformat(plain(row["properties"]["Cycle Date"])[:10])
        except ValueError:
            return None

    def read_cycle_text(self, row: dict) -> dict[str, str]:
        """El ciclo como texto plano, sin validar. Para dar contexto al editor
        aunque el ciclo sea antiguo y no cumpla las reglas actuales."""
        p = row["properties"]
        keys = ["Thesis Headline", "Hero Note", "Digest Summary", "Most Important Delta", "Live Readout Label",
                "Live Readout Value", "Live Readout Value Accent", "Live Readout Source", "Callout Tag", "Callout Text"]
        out = {k: plain(p.get(k)) for k in keys}
        out["Findings"] = [
            {k: plain(f["properties"].get(k)) for k in ("Vector", "Stat", "Stat Unit", "Finding", "Source Label")}
            | {"Vector": sel(f["properties"].get("Vector"))}
            for f in (self.page(fid) for fid in rel(p.get("Findings")))
        ]
        return out

    def read_cycle(self, row: dict) -> Cycle:
        p = row["properties"]
        findings = [self.read_finding(self.page(fid)) for fid in rel(p["Findings"])]
        pubs = [self.page(pid) for pid in rel(p["Publications Cited"])]
        editorial = EditorialDraft(
            thesis_headline=spans_from(p["Thesis Headline"]),
            hero_note=plain(p["Hero Note"]),
            digest_summary=[l.lstrip("-• ").strip() for l in plain(p["Digest Summary"]).splitlines() if l.strip()],
            most_important_delta=plain(p["Most Important Delta"]),
            vectors_covered=msel(p["Vectors Covered"]),
            findings=findings,
            live_readout=LiveReadout(
                label=plain(p["Live Readout Label"]),
                value=plain(p["Live Readout Value"]),
                value_accent=plain(p["Live Readout Value Accent"]),
                source=plain(p["Live Readout Source"]),
            ),
            callout=Callout(
                tag=plain(p["Callout Tag"]),
                text=plain(p["Callout Text"]),
                link_label=plain(p["Callout Link Label"]),
            ),
        )
        return Cycle(
            notion_id=row["id"],
            cycle_date=self.cycle_date(row),
            status=sel(p["Status"]) or "Draft",
            editorial=editorial,
            publications_cited=[plain(pg["properties"]["UID"]) for pg in pubs],
            publications_added=int(num(p["Publications Added"]) or 0),
        )

    def read_finding(self, page: dict) -> Finding:
        p = page["properties"]
        pub_ids = rel(p["Publication"])
        uid = plain(self.page(pub_ids[0])["properties"]["UID"]) if pub_ids else None
        return Finding(
            notion_id=page["id"],
            vector=sel(p["Vector"]),
            stat=plain(p["Stat"]),
            stat_unit=plain(p["Stat Unit"]),
            finding=plain(p["Finding"]),
            body=plain(p["Body"]),
            source_label=plain(p["Source Label"]),
            source_url=p["Source URL"]["url"],
            publication_uid=uid,
        )

    def write_cycle(self, cycle: Cycle, pub_ids: dict[str, str], report_blocks: list) -> str:
        e = cycle.editorial
        finding_ids = []
        for i, f in enumerate(e.findings, 1):
            props = {
                "Title": {"title": rich(f"{cycle.cycle_date} · {i} · {f.vector}")},
                "Vector": {"select": {"name": f.vector}},
                "Stat": {"rich_text": rich(f.stat)},
                "Stat Unit": {"rich_text": rich(f.stat_unit)},
                "Finding": {"rich_text": rich(f.finding)},
                "Body": {"rich_text": rich(f.body)},
                "Source Label": {"rich_text": rich(f.source_label)},
                "Source URL": {"url": str(f.source_url)},
            }
            if f.publication_uid and f.publication_uid in pub_ids:
                props["Publication"] = {"relation": [{"id": pub_ids[f.publication_uid]}]}
            finding_ids.append(self.create(self.ids.findings, props))

        props = {
            "Cycle Date": {"title": rich(cycle.cycle_date.isoformat())},
            "Status": {"select": {"name": "Draft"}},
            "Thesis Headline": {"rich_text": rich_spans(e.thesis_headline)},
            "Hero Note": {"rich_text": rich(e.hero_note)},
            "Digest Summary": {"rich_text": rich("\n".join(f"- {b}" for b in e.digest_summary))},
            "Most Important Delta": {"rich_text": rich(e.most_important_delta)},
            "Vectors Covered": {"multi_select": [{"name": v} for v in e.vectors_covered]},
            "Live Readout Label": {"rich_text": rich(e.live_readout.label)},
            "Live Readout Value": {"rich_text": rich(e.live_readout.value)},
            "Live Readout Value Accent": {"rich_text": rich(e.live_readout.value_accent)},
            "Live Readout Source": {"rich_text": rich(e.live_readout.source)},
            "Callout Tag": {"rich_text": rich(e.callout.tag)},
            "Callout Text": {"rich_text": rich(e.callout.text)},
            "Callout Link Label": {"rich_text": rich(e.callout.link_label)},
            "Findings": {"relation": [{"id": i} for i in finding_ids]},
            "Publications Cited": {"relation": [{"id": pub_ids[u]} for u in cycle.publications_cited if u in pub_ids]},
            "Publications Added": {"number": cycle.publications_added},
        }
        page_id = self.create(self.ids.cycles, props)
        self.append(page_id, report_blocks)
        return page_id

    def set_status(self, page_id: str, status: str) -> None:
        self.update(page_id, {"Status": {"select": {"name": status}}})

    # ------------------------------------------------------------ publicaciones

    def publications(self) -> list[dict]:
        return list(self.query(self.ids.publications))

    def publication_ids_by_uid(self) -> dict[str, str]:
        return {plain(p["properties"]["UID"]): p["id"] for p in self.publications()}

    def write_publication(self, pub: Publication, today: date) -> str:
        figures = "\n".join(
            f"- {k.value}: {k.claim} · “{k.quote}”{f' ({k.location})' if k.location else ''}" for k in pub.key_figures
        )
        props = {
            "Title": {"title": rich(pub.title)},
            "UID": {"rich_text": rich(pub.uid)},
            "Publisher": {"select": {"name": pub.publisher}},
            "URL": {"url": str(pub.url)},
            "Publication Date": {"date": {"start": pub.publication_date.isoformat()}},
            "Discovery Date": {"date": {"start": today.isoformat()}},
            "Tier": {"select": {"name": pub.tier}},
            "Type": {"select": {"name": pub.type}},
            "Vector": {"multi_select": [{"name": v} for v in pub.vectors]},
            "Country Scope": {"multi_select": [{"name": c} for c in pub.country_scope]},
            "Abstract": {"rich_text": rich(pub.abstract)},
            "Key Figures": {"rich_text": rich(figures)},
        }
        if pub.pdf_url:
            props["PDF URL"] = {"url": str(pub.pdf_url)}
        return self.create(self.ids.publications, props)

    # ------------------------------------------------------------ métricas

    def metrics(self) -> list[Metric]:
        out = []
        for row in self.query(self.ids.metrics):
            p = row["properties"]
            if dt(p["Date"]) is None or num(p["Last"]) is None:
                continue
            out.append(
                Metric(
                    notion_id=row["id"],
                    name=plain(p["Metric"]),
                    vector=sel(p["Vector"]),
                    unit=sel(p["Unit"]),
                    last=num(p["Last"]),
                    prev=num(p["Prev"]),
                    delta=num(p["Delta"]),
                    unit_delta=plain(p["Unit Delta"]) or None,
                    source=plain(p["Source"]),
                    date=dt(p["Date"]),
                    cadence=sel(p["Cadence"]),
                    order=int(num(p["Order"]) or 0),
                    status=sel(p["Status"]) or "Active",
                )
            )
        return sorted(out, key=lambda m: m.order)

    def write_metric(self, m: Metric) -> None:
        assert m.notion_id
        self.update(
            m.notion_id,
            {
                "Last": {"number": m.last},
                "Prev": {"number": m.prev},
                "Delta": {"number": m.delta},
                "Unit Delta": {"rich_text": rich(m.unit_delta or "")},
                "Source": {"rich_text": rich(m.source)},
                "Date": {"date": {"start": m.date.isoformat()}},
            },
        )


# ---------------------------------------------------------------- bloques de página

def heading(text: str) -> dict:
    return {"type": "heading_2", "heading_2": {"rich_text": rich(text)}}


def para(text: str) -> dict:
    return {"type": "paragraph", "paragraph": {"rich_text": rich(text)}}


def bullet(text: str) -> dict:
    return {"type": "bulleted_list_item", "bulleted_list_item": {"rich_text": rich(text)}}
