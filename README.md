# The Bridge Insights · pipeline

Investigación, equipo editorial y publicación del observatorio quincenal de mercado laboral tech e IA.
Corre en **Google Cloud Run Jobs**, guarda todo en **Notion** (revisión e histórico) y publica **JSON estáticos** que lee la web de **WordPress** con el plugin `tb-insights`.

```
Cloud Scheduler (lunes 07:40)
  └─ Job insights-research
       1. Investigador (Claude + búsqueda y lectura web) → publicaciones y lecturas, cada cifra con cita literal
       2. Cálculos en código (sin LLM)                   → deltas, series atrasadas
       3. Editor (Claude)                                → titular, 3 hallazgos, callout, live readout
       4. Revisión: reglas de estilo en código + revisor independiente (Claude) que comprueba cada cifra en su fuente
          └─ si hay errores, una ronda de corrección del editor y nueva revisión
       5. Notion: publicaciones, métricas y ciclo en Status = Draft, con el informe de revisión en la página
       6. Aviso (Slack) con el enlace

Persona de The Bridge revisa en Notion, corrige si hace falta y pone Status = Approved

Cloud Scheduler (cada hora, 8–22)
  └─ Job insights-publish
       1. Lee el ciclo Approved tal y como está en Notion (con las correcciones)
       2. Valida (3 hallazgos en orden, titular ≤ 12 palabras…)
       3. Sube JSON a Cloud Storage → v1/latest.json, v1/cycles/<fecha>.json, v1/index.json, …
       4. Ciclo → Published, el anterior → Superseded
       5. Llama a WordPress para que refresque la caché al momento
```

Principios:
- **El LLM no calcula.** Busca, extrae y redacta; las deltas y los atrasos salen de `calc.py`.
- **Ninguna cifra sin cita literal** de la fuente primaria, y un revisor que no la escribió la comprueba.
- **Una persona aprueba siempre** antes de publicar (sostiene la declaración de revisión humana y el art. 50.4 del AI Act).
- **Notion es el histórico, el JSON es lo que se publica.** WordPress nunca habla con Notion.

## Estructura

```
src/insights/
  models.py      contrato de datos (Pydantic): lo que escriben los agentes, lo que va a Notion, el JSON público
  calc.py        cálculos deterministas (deltas, cadencias, nº de quincena)
  style.py       reglas de voz comprobables con código
  agent.py       bucle de agente sobre la API de Claude (herramientas web + submit con esquema)
  research.py    job de investigación
  publish.py     job de publicación
  notion.py      lectura/escritura en las 4 bases actuales
  prompts/       investigador, plan de búsqueda (sources.md), editor, revisor y voz (versionados con el código)
schema/v1/       JSON Schema público (contrato con WordPress): `insights schema`
infra/deploy.sh  despliegue en GCP
wordpress/tb-insights/  plugin de WordPress
tests/           tests de la parte determinista
```

## Puesta en marcha

### 1. Notion (una vez)
- En la base **Biweekly Reports**, añade la opción **`Approved`** a la propiedad `Status` (hoy tiene Draft, Published, Superseded).
- Crea una integración interna en notion.so/my-integrations y compártele las cuatro bases: Biweekly Reports, Findings, Tech Labor Market Publications y Living Dashboard Metrics. Su token es `NOTION_TOKEN`.
- Las propiedades `Local Digest Path`, `Local State Path` y `PDF Local Path` dejan de usarse; se pueden borrar cuando el sistema antiguo esté apagado.

### 2. Local
```bash
python -m venv .venv && . .venv/bin/activate && pip install -e ".[dev]"
pytest
cp .env.example .env   # rellena las claves
set -a; source .env; set +a
insights research --force --dry-run   # investiga y redacta, imprime el resultado, no escribe en Notion
insights publish --dry-run            # imprime el JSON del ciclo Approved
```

### 3. GCP
```bash
PROJECT_ID=tu-proyecto ./infra/deploy.sh
# y después, una versión por secreto:
printf '%s' "$ANTHROPIC_API_KEY" | gcloud secrets versions add ANTHROPIC_API_KEY --data-file=-
printf '%s' "$NOTION_TOKEN"      | gcloud secrets versions add NOTION_TOKEN --data-file=-
openssl rand -hex 32 | tee /dev/stderr | gcloud secrets versions add WP_REVALIDATE_SECRET --data-file=-
printf ' '                       | gcloud secrets versions add SLACK_WEBHOOK_URL --data-file=-   # o la URL real
```
Los jobs fallan al arrancar si un secreto no tiene ninguna versión: crea las cuatro aunque Slack quede vacío.

Prueba: `gcloud run jobs execute insights-research --region europe-west1 --args=research,--force,--dry-run` y mira el log.

### 4. WordPress
El plugin pinta **la misma página que estaba publicada** en thebridge.tech/insights (su HTML, su CSS y su script, con las clases `ins-*` y del design system), pero con los datos del JSON en lugar de escritos a mano.

1. Sube `wordpress/tb-insights/` a `wp-content/plugins/` (o como zip desde *Plugins → Añadir nuevo → Subir plugin*) y actívalo.
2. En `wp-config.php`:
   ```php
   define('TBI_DATA_URL', 'https://storage.googleapis.com/tb-insights-data/v1');
   define('TBI_SECRET', 'el valor de WP_REVALIDATE_SECRET');
   define('TBI_USO_IA_FECHA', 'enero 2027');   // fecha de la declaración de uso de IA
   ```
   Opcionales: `TBI_USO_IA_URL`, `TBI_CONTACT`, `TBI_HUBSPOT_FORM`, `TBI_HERO_IMAGE` (ver cabecera de `tb-insights.php`).
3. En la página /insights, en Elementor, sustituye el widget HTML que contiene la página por un widget **Shortcode** con `[tbi_insights]`.
4. Opcional: una página /insights/uso-de-ia/ con `[tbi_uso_ia]`, para que la declaración tenga URL propia (en la página se abre como cuadro de diálogo).
5. Si la caché de página no es WP Rocket, LiteSpeed, W3TC ni SiteGround, engancha vuestra purga a `do_action('tbi_purge')`.

Qué sale de los datos: titular, entradilla y cifra destacada del hero; número de publicaciones; la línea de resumen del digest; la tesis que se pinta al hacer scroll (`most_important_delta`); los tres hallazgos con su enlace a la librería; las conclusiones; la tabla del dashboard (con series pendientes de nueva edición); y la librería entera (el script la recibe en `window.TBI_PUBS`).
Texto fijo, editable en `templates/`: metodología, nota de uso de IA, suscripción y la declaración «Cómo usamos la IA» (`templates/uso-ia.php`, con los cambios marcados con `CAMBIO`).

Sin aviso del pipeline, el plugin se refresca solo cada 6 horas. Si el bucket no responde, sigue mostrando la última versión buena.

## JSON público (v1)

| Fichero | Qué tiene | Caché |
|---|---|---|
| `v1/latest.json` | ciclo publicado + dashboard + librería (lo que usa el plugin) | 5 min |
| `v1/cycles/<fecha>.json` | el mismo contenido congelado por ciclo (histórico público) | 1 día |
| `v1/index.json` | lista de ciclos con titular y ruta | 5 min |
| `v1/metrics.json`, `v1/publications.json` | partes sueltas, por si otra web las necesita | 5 min |

El contrato está en `schema/v1/`. Un cambio incompatible sube a `v2/` sin romper `v1/`.

## Migración desde el sistema actual
1. El ciclo del 28/12/2026 lo hace todavía el sistema antiguo (tareas programadas en el Mac + sitio Astro).
2. Ciclo de enero: este pipeline en paralelo con `--dry-run`, comparando resultado.
3. Siguiente ciclo: este pipeline en real; se desactivan las tareas "Tech labor market biweekly tracker" e "Insights editorial team".
4. Cuando la página de WordPress esté lista, insights.tech-thebridge.com redirige a thebridge.tech/insights.

## Pendiente
- Revisar `prompts/sources.md` contra el `references/discovery-queries.md` original de la skill `tech-labor-market-tracker`, que no estaba en `~/Documents/tech-labor-tracker`.
- Páginas de archivo por ciclo en WordPress a partir de `index.json`.
- Envío de la newsletter (Brevo) como paso del job de publicación.
- Botón de Notion "Publicar ahora" que dispare el job sin esperar a la hora siguiente.
