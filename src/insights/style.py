"""Revisión de estilo determinista: las reglas de voz que se pueden comprobar con
código se comprueban con código, sin gastar tokens ni depender del criterio de un
modelo. Lo que no se puede expresar como patrón lo revisa el agente revisor."""
from __future__ import annotations

import re
from dataclasses import dataclass

from .models import EditorialDraft, ReviewIssue


@dataclass(frozen=True)
class Rule:
    pattern: re.Pattern[str]
    message: str
    severity: str = "error"


def _r(p: str) -> re.Pattern[str]:
    return re.compile(p, re.IGNORECASE)


RULES: list[Rule] = [
    Rule(re.compile("\u2014"), "Raya larga (—): usa comas, paréntesis o reformula"),
    Rule(_r(r"\bno es\b[^.;:]{1,60},\s*(sino|es)\b"), "Patrón «No es X, es Y»"),
    Rule(_r(r"\bmenos\b[^.;:]{1,40},\s*más\b"), "Patrón «Menos X, más Y»"),
    Rule(_r(r"\bmucho más que\b"), "Patrón «Mucho más que»"),
    Rule(_r(r"^de\s[^.]{1,40}\sa\s"), "Gancho «De X a Y»", "warning"),
    Rule(re.compile('"'), "Comillas rectas: usa comillas curvas “…”"),
    Rule(re.compile(r"https?://|www\."), "URL en el texto: la fuente va en source_url, no en la prosa"),
    Rule(re.compile(r"\d\s%"), "Espacio entre la cifra y %: escribe «62%»", "warning"),
    Rule(_r(r"\bpost\b"), "Anglicismo: «post» (artículo, entrada)", "warning"),
    Rule(re.compile("[\U0001F300-\U0001FAFF\u2600-\u27BF]"), "Emoji"),
    Rule(_r(r"\bestamos viendo\b"), "Calco: «estamos viendo»", "warning"),
    Rule(_r(r"\bvale la pena (notar|mencionar|destacar)\b"), "Calco: «vale la pena notar»", "warning"),
    Rule(_r(r"\bes importante (mencionar|destacar|notar) que\b"), "Calco: «es importante mencionar que»", "warning"),
    Rule(_r(r"\ben términos de\b"), "Calco: «en términos de»", "warning"),
    Rule(_r(r"\bdicho esto\b"), "Calco: «dicho esto»", "warning"),
    Rule(_r(r"\ben última instancia\b"), "Calco: «en última instancia»", "warning"),
    Rule(_r(r"\bal final del día\b"), "Calco: «al final del día»", "warning"),
    Rule(_r(r"\btomar acción\b"), "Calco: «tomar acción»", "warning"),
    Rule(_r(r"\bsoportar\b"), "Anglicismo: «soportar» por support", "warning"),
    Rule(_r(r"\baplicar a\b"), "Anglicismo: «aplicar a» por apply to", "warning"),
    Rule(_r(r"\bactualmente\b"), "Anglicismo frecuente: «actualmente» por currently", "warning"),
    Rule(_r(r"\bremover\b"), "Anglicismo: «remover» por remove", "warning"),
]

# Fragmentos de 1-3 palabras seguidos, tipo «Un programa. Un objetivo. Un resultado.»
FRAGMENTS = re.compile(r"(?:\b[\wáéíóúñ]+(?:\s[\wáéíóúñ]+){0,2}\.\s){3,}", re.IGNORECASE)


def _texts(draft: EditorialDraft) -> list[tuple[str, str]]:
    out: list[tuple[str, str]] = [
        ("thesis_headline", draft.headline_text),
        ("hero_note", draft.hero_note),
        ("most_important_delta", draft.most_important_delta),
        ("live_readout.label", draft.live_readout.label),
        ("live_readout.source", draft.live_readout.source),
        ("callout.text", draft.callout.text),
        ("callout.tag", draft.callout.tag),
    ]
    out += [(f"digest_summary[{i}]", s) for i, s in enumerate(draft.digest_summary)]
    for i, f in enumerate(draft.findings):
        out += [
            (f"findings[{i}].finding", f.finding),
            (f"findings[{i}].body", f.body),
            (f"findings[{i}].stat_unit", f.stat_unit),
        ]
    return out


def lint(draft: EditorialDraft) -> list[ReviewIssue]:
    issues: list[ReviewIssue] = []
    for field, text in _texts(draft):
        for rule in RULES:
            if rule.pattern.search(text):
                issues.append(ReviewIssue(field=field, severity=rule.severity, message=rule.message))
        if FRAGMENTS.search(text):
            issues.append(ReviewIssue(field=field, severity="error", message="Frases fragmentadas en serie"))
    headline = draft.headline_text.strip()
    if headline and headline[0].isalpha() and sum(w[:1].isupper() for w in headline.split()[1:]) > 2:
        issues.append(ReviewIssue(field="thesis_headline", severity="warning", message="Parece Title Case: usa sentence case"))
    if not any(s.emphasis != "none" for s in draft.thesis_headline):
        issues.append(ReviewIssue(field="thesis_headline", severity="warning", message="Sin palabra destacada en el titular"))
    return issues
