"""Modelo de datos del pipeline.

Es el contrato entre las tres partes: lo que escriben los agentes, lo que se
guarda en Notion y lo que se publica en JSON para WordPress. Si algo no pasa
estas validaciones, no se escribe ni se publica.
"""
from __future__ import annotations

from datetime import date as Date, datetime
from typing import Literal

from pydantic import BaseModel, Field, HttpUrl, field_validator, model_validator

Vector = Literal["V1 Demand", "V2 Salaries", "V3 AI Impact", "V4 Training"]
VECTOR_ORDER: list[str] = ["V1 Demand", "V2 Salaries", "V3 AI Impact", "V4 Training"]
Tier = Literal["A", "B", "C"]
Cadence = Literal["Monthly", "Quarterly", "Biannual", "Annual", "Biennial", "One-off"]
Unit = Literal["pp", "%", "USD", "M"]
CycleStatus = Literal["Draft", "Approved", "Published", "Superseded"]
PubType = Literal["Report", "Article", "Dataset", "Working Paper", "Index", "Press Release", "Survey"]
Country = Literal["Spain", "United States", "EU", "Global", "Other"]


class Strict(BaseModel):
    model_config = {"extra": "forbid"}


# ---------------------------------------------------------------- investigación

class KeyFigure(Strict):
    value: str = Field(description="La cifra tal como la da la fuente, p. ej. '62%' o '1,2 M'")
    claim: str = Field(description="Qué mide, en castellano, una frase")
    quote: str = Field(description="Cita literal corta de la fuente que contiene la cifra (idioma original)")
    location: str = Field("", description="Página, sección o tabla donde está")


class Publication(Strict):
    uid: str = Field(description="publisher-slug:año:titulo-slug, clave estable de deduplicación")
    title: str
    publisher: str
    url: HttpUrl = Field(description="URL de la fuente primaria, la que se ha leído")
    pdf_url: HttpUrl | None = None
    publication_date: Date
    tier: Tier
    type: PubType = "Report"
    vectors: list[Vector] = Field(min_length=1)
    country_scope: list[Country] = Field(default_factory=list)
    abstract: str = Field(description="2-3 frases en castellano")
    key_figures: list[KeyFigure] = Field(default_factory=list, max_length=8)

    @field_validator("uid")
    @classmethod
    def _uid_format(cls, v: str) -> str:
        if v.count(":") != 2 or " " in v:
            raise ValueError("uid debe ser publisher-slug:año:titulo-slug, sin espacios")
        return v.lower()


class MetricReading(Strict):
    metric: str = Field(description="Nombre exacto de la serie en el dashboard")
    value: float
    date: Date = Field(description="Fecha de publicación de la lectura")
    source: str = Field(description="Etiqueta corta del publisher")
    source_url: HttpUrl
    quote: str = Field(description="Cita literal que contiene la cifra")


class ResearchResult(Strict):
    publications: list[Publication] = Field(default_factory=list)
    metric_readings: list[MetricReading] = Field(default_factory=list)
    overdue_not_released: list[str] = Field(
        default_factory=list, description="Series atrasadas cuya nueva edición aún no ha salido"
    )
    notes: str = ""


# ---------------------------------------------------------------- dashboard

class Metric(Strict):
    notion_id: str | None = None
    name: str
    vector: Vector
    unit: Unit
    last: float
    prev: float | None = None
    delta: float | None = None
    unit_delta: str | None = None
    source: str
    date: Date
    cadence: Cadence | None = None
    order: int = 0
    status: Literal["Active", "Archived"] = "Active"


# ---------------------------------------------------------------- editorial

class Span(Strict):
    text: str
    emphasis: Literal["none", "accent", "underline"] = "none"


class Finding(Strict):
    notion_id: str | None = None
    vector: Vector
    stat: str = Field(description="La cifra hero, p. ej. '62%' o '7×'")
    stat_unit: str = Field(description="Caption corto bajo la cifra")
    finding: str = Field(max_length=160, description="La afirmación, una frase")
    body: str = Field(max_length=700, description="Párrafo de apoyo, 2-4 frases, con cifras de la misma fuente o del dashboard")
    source_label: str = Field(description="Publisher · Informe año")
    source_url: HttpUrl
    publication_uid: str | None = None


class LiveReadout(Strict):
    label: str = Field(max_length=90, description="Qué mide la cifra, corto")
    value: str = Field(max_length=12, description="Solo el número, p. ej. '47,9'")
    value_accent: str = Field("", max_length=12, description="Unidad o sufijo que va en color, p. ej. '%' o ' pp'. Nada más")
    source: str = Field(max_length=70, description="Etiqueta corta: 'Eurostat · dic 2026'. Sin URL")


class Callout(Strict):
    tag: str = Field(max_length=40)
    text: str = Field(max_length=600)
    link_label: str = Field("", description="Vacío salvo que se indique un destino para el enlace")


class EditorialDraft(Strict):
    thesis_headline: list[Span] = Field(min_length=1)
    hero_note: str = Field(max_length=300, description="1-2 frases")
    digest_summary: list[str] = Field(min_length=3, max_length=5, description="Cada línea, una idea con su cifra y su fuente entre paréntesis; sin URL")
    most_important_delta: str
    vectors_covered: list[Vector] = Field(min_length=1)
    findings: list[Finding] = Field(min_length=3, max_length=3)
    live_readout: LiveReadout
    callout: Callout

    @model_validator(mode="after")
    def _checks(self) -> "EditorialDraft":
        words = len(" ".join(s.text for s in self.thesis_headline).split())
        if words > 12:
            raise ValueError(f"El titular tiene {words} palabras; máximo 12")
        order = [VECTOR_ORDER.index(f.vector) for f in self.findings]
        if order != sorted(order):
            raise ValueError("Los hallazgos van en orden de vector (V1, V2, V3, V4)")
        return self

    @property
    def headline_text(self) -> str:
        return "".join(s.text for s in self.thesis_headline)


class ReviewIssue(Strict):
    field: str = Field(description="Dónde está: 'findings[1].stat', 'thesis_headline', 'callout.text'…")
    severity: Literal["error", "warning"]
    message: str
    suggestion: str = ""


class Review(Strict):
    figures_verified: bool = Field(description="True solo si todas las cifras se han comprobado contra su fuente")
    issues: list[ReviewIssue] = Field(default_factory=list)

    @property
    def blocking(self) -> list[ReviewIssue]:
        return [i for i in self.issues if i.severity == "error"]


# ---------------------------------------------------------------- ciclo

class Cycle(Strict):
    notion_id: str | None = None
    cycle_date: Date
    status: CycleStatus = "Draft"
    editorial: EditorialDraft
    publications_cited: list[str] = Field(default_factory=list, description="UIDs")
    publications_added: int = 0


# ---------------------------------------------------------------- JSON público v1

class PublicMetric(Strict):
    name: str
    vector: Vector
    unit: Unit
    last: float
    prev: float | None
    delta: float | None
    unit_delta: str | None
    source: str
    date: Date
    cadence: Cadence | None
    overdue: bool


class PublicPublication(Strict):
    uid: str
    title: str
    publisher: str
    url: str
    publication_date: Date
    tier: Tier
    type: str
    vectors: list[Vector]
    country_scope: list[str]
    abstract: str
    discovery_date: Date | None = None
    pdf_url: str | None = None


class PublicCycle(Strict):
    cycle_date: Date
    issue: int
    thesis_headline: list[Span]
    hero_note: str
    digest_summary: list[str]
    most_important_delta: str
    vectors_covered: list[Vector]
    findings: list[Finding]
    live_readout: LiveReadout
    callout: Callout
    publications_cited: list[str]
    publications_new: list[str] = Field(default_factory=list, description="UIDs incorporados en este ciclo")
    publications_total: int = 0


class Snapshot(Strict):
    schema_version: Literal["1"] = "1"
    generated_at: datetime
    cycle: PublicCycle
    metrics: list[PublicMetric]
    publications: list[PublicPublication]


class CycleIndexEntry(Strict):
    cycle_date: Date
    issue: int
    headline: str
    path: str


class CycleIndex(Strict):
    schema_version: Literal["1"] = "1"
    generated_at: datetime
    latest: str
    cycles: list[CycleIndexEntry]
