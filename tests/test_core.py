from datetime import date

import pytest
from pydantic import ValidationError

from insights import calc, style
from insights.agent import inline_schema
from insights.models import (
    Callout,
    Cycle,
    EditorialDraft,
    Finding,
    LiveReadout,
    Metric,
    MetricReading,
    PublicPublication,
    ResearchResult,
    Snapshot,
    Span,
)
from insights.publish import build_snapshot


def metric(**kw):
    base = dict(name="Ofertas IA", vector="V1 Demand", unit="%", last=10.0, source="Indeed", date=date(2026, 10, 1), cadence="Monthly")
    return Metric(**{**base, **kw})


def finding(vector="V1 Demand", **kw):
    base = dict(vector=vector, stat="62%", stat_unit="prima salarial IA", finding="La prima por IA crece.",
                body="Texto de apoyo.", source_label="PwC · AI Jobs Barometer 2026", source_url="https://www.pwc.com/x")
    return Finding(**{**base, **kw})


def draft(**kw):
    base = dict(
        thesis_headline=[Span(text="La IA ya pide "), Span(text="experiencia", emphasis="accent")],
        hero_note="Sale del barómetro de PwC.",
        digest_summary=["uno", "dos", "tres"],
        most_important_delta="La prima sube 6 pp (PwC, 2026).",
        vectors_covered=["V1 Demand", "V2 Salaries", "V3 AI Impact"],
        findings=[finding("V1 Demand"), finding("V2 Salaries"), finding("V3 AI Impact")],
        live_readout=LiveReadout(label="Prima IA", value="62", value_accent="%", source="PwC 2026"),
        callout=Callout(tag="Para The Bridge", text="Los equipos necesitan práctica aplicada."),
    )
    return EditorialDraft(**{**base, **kw})


# ------------------------------------------------------------ calc

def test_overdue_by_cadence():
    assert calc.is_overdue(metric(date=date(2026, 10, 1)), date(2026, 12, 18))
    assert not calc.is_overdue(metric(date=date(2026, 12, 1)), date(2026, 12, 18))
    assert not calc.is_overdue(metric(cadence="One-off", date=date(2020, 1, 1)), date(2026, 12, 18))


def test_apply_reading_pp_and_usd():
    r = MetricReading(metric="Ofertas IA", value=13.5, date=date(2026, 11, 1), source="Indeed",
                      source_url="https://x.org", quote="13.5%")
    m = calc.apply_reading(metric(), r)
    assert (m.prev, m.last, m.delta, m.unit_delta) == (10.0, 13.5, 3.5, None)

    usd = metric(unit="USD", last=100_000)
    m2 = calc.apply_reading(usd, r.model_copy(update={"value": 110_000}))
    assert (m2.delta, m2.unit_delta) == (10.0, "%")


def test_older_reading_is_ignored():
    r = MetricReading(metric="Ofertas IA", value=1, date=date(2026, 9, 1), source="s", source_url="https://x.org", quote="q")
    assert calc.apply_reading(metric(), r) is None


def test_cycle_due_and_issue():
    assert calc.cycle_due(None, date(2026, 12, 28))
    assert not calc.cycle_due(date(2026, 12, 21), date(2026, 12, 28))
    assert calc.cycle_due(date(2026, 12, 14), date(2026, 12, 28))
    assert calc.issue_number([date(2026, 9, 7), date(2026, 9, 21)], date(2026, 10, 5)) == 3


# ------------------------------------------------------------ modelo

def test_draft_requires_three_findings_in_order():
    with pytest.raises(ValidationError):
        draft(findings=[finding(), finding("V2 Salaries")])
    with pytest.raises(ValidationError):
        draft(findings=[finding("V3 AI Impact"), finding("V1 Demand"), finding("V2 Salaries")])


def test_headline_max_12_words():
    with pytest.raises(ValidationError):
        draft(thesis_headline=[Span(text="uno dos tres cuatro cinco seis siete ocho nueve diez once doce trece")])


def test_tool_schemas_have_no_refs():
    for model in (ResearchResult, EditorialDraft):
        assert "$ref" not in str(inline_schema(model))


# ------------------------------------------------------------ estilo

def test_lint_catches_banned_patterns():
    bad = draft(hero_note='No es formación, es transformación — "de verdad".')
    messages = {i.message for i in style.lint(bad)}
    assert "Patrón «No es X, es Y»" in messages
    assert any("Raya larga" in m for m in messages)
    assert any("Comillas rectas" in m for m in messages)


def test_lint_clean_draft_has_no_errors():
    assert not [i for i in style.lint(draft()) if i.severity == "error"]


# ------------------------------------------------------------ snapshot

def test_snapshot_round_trip():
    cyc = Cycle(cycle_date=date(2026, 12, 14), editorial=draft(), publications_cited=["pwc:2026:ai-jobs"])
    pubs = [PublicPublication(uid="pwc:2026:ai-jobs", title="AI Jobs Barometer", publisher="PwC", url="https://pwc.com",
                              publication_date=date(2026, 6, 1), tier="A", type="Report", vectors=["V2 Salaries"],
                              country_scope=["Global"], abstract="…", discovery_date=date(2026, 12, 14))]
    snap = build_snapshot(cyc, 7, [metric()], pubs, date(2026, 12, 18))
    assert snap.cycle.publications_new == ["pwc:2026:ai-jobs"] and snap.cycle.publications_total == 1
    again = Snapshot.model_validate_json(snap.model_dump_json())
    assert again.cycle.issue == 7
    assert again.metrics[0].overdue is True
    assert again.cycle.findings[0].notion_id is None


def test_lint_catches_urls_in_prose():
    bad = draft(digest_summary=["uno (https://x.org)", "dos", "tres"])
    assert any("URL en el texto" in i.message for i in style.lint(bad))


def test_live_readout_value_accent_is_short():
    with pytest.raises(ValidationError):
        LiveReadout(label="x", value="47,9%", value_accent="32,7% en 2025 · el 22,6% la usó para trabajar", source="Eurostat")


def test_cache_breakpoint_only_on_last_message():
    from insights.agent import _with_cache_breakpoint
    msgs = [
        {"role": "user", "content": "hola"},
        {"role": "assistant", "content": [{"type": "text", "text": "a"}, {"type": "web_search_tool_result", "content": []}]},
    ]
    out = _with_cache_breakpoint(msgs)
    assert out[1]["content"][0]["cache_control"] == {"type": "ephemeral"}
    assert "cache_control" not in out[1]["content"][1]
    assert out[0]["content"] == "hola" and "cache_control" not in msgs[1]["content"][0]  # no muta el original


def test_usage_cost():
    from types import SimpleNamespace as NS
    from insights.agent import Usage
    u = Usage()
    u.add("investigador", "claude-opus-5-5", NS(input_tokens=1_000_000, output_tokens=100_000, cache_creation_input_tokens=0,
                                                cache_read_input_tokens=1_000_000, server_tool_use=NS(web_search_requests=10)))
    assert round(u.total(), 2) == round(4 + 2 + 0.2 + 0.1, 2)


def test_publisher_fallback_for_other():
    from insights.publish import _publisher
    assert _publisher("Other", "Dice Tech Job Report — November 2026") == "Dice Tech Job Report"
    assert _publisher("OECD", "x") == "OECD"
