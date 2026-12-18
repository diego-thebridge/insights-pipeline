"""Punto de entrada. Cloud Run Jobs lanza `insights research` o `insights publish`."""
from __future__ import annotations

import json
import logging
from pathlib import Path

import typer

from .config import settings

app = typer.Typer(add_completion=False, help="Pipeline de The Bridge Insights")


@app.callback()
def _setup(verbose: bool = False) -> None:
    logging.basicConfig(level=logging.DEBUG if verbose else logging.INFO, format="%(levelname)s %(name)s · %(message)s")


@app.command()
def research(force: bool = typer.Option(False, help="Ignora la cadencia de 14 días"),
             dry_run: bool = typer.Option(False, help="No escribe en Notion; imprime el resultado")) -> None:
    """Investiga, redacta y revisa; deja el ciclo en Notion como Draft."""
    from .research import run_research

    run_research(settings(), force=force, dry_run=dry_run)


@app.command()
def publish(dry_run: bool = typer.Option(False, help="No sube nada; imprime el JSON")) -> None:
    """Publica el ciclo Approved más reciente en JSON y avisa a WordPress."""
    from .publish import run_publish

    run_publish(settings(), dry_run=dry_run)


@app.command()
def schema(out: Path = Path("schema/v1")) -> None:
    """Genera el JSON Schema público (contrato con WordPress)."""
    from .models import CycleIndex, Snapshot

    out.mkdir(parents=True, exist_ok=True)
    (out / "snapshot.schema.json").write_text(json.dumps(Snapshot.model_json_schema(), ensure_ascii=False, indent=2))
    (out / "index.schema.json").write_text(json.dumps(CycleIndex.model_json_schema(), ensure_ascii=False, indent=2))
    typer.echo(f"Esquemas escritos en {out}")


if __name__ == "__main__":
    app()
