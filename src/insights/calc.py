"""Cálculos deterministas. Aquí no entra ningún modelo de lenguaje: las cifras
se mueven con código para que una delta nunca salga de un LLM."""
from __future__ import annotations

from datetime import date

from .models import Metric, MetricReading

# Días máximos que puede tener una lectura antes de considerarse atrasada
# (periodo de la cadencia × 1,5 aprox.). One-off nunca caduca.
MAX_AGE_DAYS: dict[str, int | None] = {
    "Monthly": 45,
    "Quarterly": 135,
    "Biannual": 270,
    "Annual": 500,
    "Biennial": 900,
    "One-off": None,
}


def is_overdue(metric: Metric, today: date) -> bool:
    if metric.status != "Active" or not metric.cadence:
        return False
    max_age = MAX_AGE_DAYS.get(metric.cadence)
    if max_age is None:
        return False
    return (today - metric.date).days > max_age


def apply_reading(metric: Metric, reading: MetricReading) -> Metric | None:
    """Devuelve la métrica actualizada, o None si la lectura no es más nueva."""
    if reading.date <= metric.date:
        return None
    prev = metric.last
    last = reading.value
    if metric.unit in ("pp", "%"):
        delta = round(last - prev, 2)
        unit_delta = None
    else:  # USD, M: variación porcentual
        delta = round((last - prev) / prev * 100, 1) if prev else None
        unit_delta = "%" if delta is not None else None
    return metric.model_copy(
        update={
            "prev": prev,
            "last": last,
            "delta": delta,
            "unit_delta": unit_delta,
            "source": reading.source,
            "date": reading.date,
        }
    )


def cycle_due(last_cycle: date | None, today: date, min_days: int = 13) -> bool:
    """Toca ciclo si nunca ha habido uno o si han pasado al menos min_days."""
    return last_cycle is None or (today - last_cycle).days >= min_days


def issue_number(cycle_dates: list[date], current: date) -> int:
    """Número de quincena: posición del ciclo entre todos los ciclos ordenados."""
    ordered = sorted(set(cycle_dates) | {current})
    return ordered.index(current) + 1
