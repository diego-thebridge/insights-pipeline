#!/usr/bin/env bash
# Despliegue en GCP: Cloud Run Jobs + Cloud Scheduler + Secret Manager + Cloud Storage.
# Uso:  PROJECT_ID=mi-proyecto ./infra/deploy.sh
# Es idempotente: se puede volver a lanzar para desplegar una versión nueva.
set -euo pipefail

PROJECT_ID="${PROJECT_ID:?Define PROJECT_ID}"
REGION="${REGION:-europe-west1}"
BUCKET="${BUCKET:-tb-insights-data}"
REPO="${REPO:-insights}"
IMAGE="${REGION}-docker.pkg.dev/${PROJECT_ID}/${REPO}/pipeline:$(git rev-parse --short HEAD 2>/dev/null || date +%s)"
SA="insights-pipeline@${PROJECT_ID}.iam.gserviceaccount.com"
SCHED_SA="insights-scheduler@${PROJECT_ID}.iam.gserviceaccount.com"

gcloud config set project "$PROJECT_ID" >/dev/null

echo "· APIs"
gcloud services enable run.googleapis.com cloudscheduler.googleapis.com secretmanager.googleapis.com \
  artifactregistry.googleapis.com cloudbuild.googleapis.com storage.googleapis.com

echo "· Cuentas de servicio"
gcloud iam service-accounts describe "$SA" >/dev/null 2>&1 || \
  gcloud iam service-accounts create insights-pipeline --display-name "Insights pipeline"
gcloud iam service-accounts describe "$SCHED_SA" >/dev/null 2>&1 || \
  gcloud iam service-accounts create insights-scheduler --display-name "Insights scheduler"

echo "· Bucket público de solo lectura para los JSON"
gcloud storage buckets describe "gs://${BUCKET}" >/dev/null 2>&1 || \
  gcloud storage buckets create "gs://${BUCKET}" --location="$REGION" --uniform-bucket-level-access
gcloud storage buckets add-iam-policy-binding "gs://${BUCKET}" --member=allUsers --role=roles/storage.objectViewer >/dev/null
gcloud storage buckets add-iam-policy-binding "gs://${BUCKET}" --member="serviceAccount:${SA}" --role=roles/storage.objectAdmin >/dev/null

echo "· Secretos (crea las versiones con: printf 'valor' | gcloud secrets versions add NOMBRE --data-file=-)"
for s in ANTHROPIC_API_KEY NOTION_TOKEN WP_REVALIDATE_SECRET SLACK_WEBHOOK_URL; do
  gcloud secrets describe "$s" >/dev/null 2>&1 || gcloud secrets create "$s" --replication-policy=automatic
  gcloud secrets add-iam-policy-binding "$s" --member="serviceAccount:${SA}" --role=roles/secretmanager.secretAccessor >/dev/null
done

echo "· Imagen"
gcloud artifacts repositories describe "$REPO" --location="$REGION" >/dev/null 2>&1 || \
  gcloud artifacts repositories create "$REPO" --repository-format=docker --location="$REGION"
gcloud builds submit --tag "$IMAGE" .

COMMON=(
  --image "$IMAGE" --region "$REGION" --service-account "$SA" --max-retries 0
  --set-env-vars "GCS_BUCKET=${BUCKET},WP_REVALIDATE_URL=https://thebridge.tech/wp-json/tb-insights/v1/revalidate"
  --set-secrets "ANTHROPIC_API_KEY=ANTHROPIC_API_KEY:latest,NOTION_TOKEN=NOTION_TOKEN:latest,WP_REVALIDATE_SECRET=WP_REVALIDATE_SECRET:latest,SLACK_WEBHOOK_URL=SLACK_WEBHOOK_URL:latest"
)

echo "· Jobs"
# max-retries 0: un reintento automático duplicaría el gasto y el ciclo; si falla, se avisa y se relanza a mano.
gcloud run jobs deploy insights-research "${COMMON[@]}" --args research --task-timeout 3600 --memory 1Gi
gcloud run jobs deploy insights-publish  "${COMMON[@]}" --args publish  --task-timeout 600  --memory 512Mi

for job in insights-research insights-publish; do
  gcloud run jobs add-iam-policy-binding "$job" --region "$REGION" \
    --member="serviceAccount:${SCHED_SA}" --role=roles/run.invoker >/dev/null
done

echo "· Programación"
schedule () {  # nombre, cron, job
  local uri="https://run.googleapis.com/v2/projects/${PROJECT_ID}/locations/${REGION}/jobs/$3:run"
  if gcloud scheduler jobs describe "$1" --location "$REGION" >/dev/null 2>&1; then
    gcloud scheduler jobs update http "$1" --location "$REGION" --schedule "$2" --time-zone "Europe/Madrid" \
      --uri "$uri" --http-method POST --oauth-service-account-email "$SCHED_SA"
  else
    gcloud scheduler jobs create http "$1" --location "$REGION" --schedule "$2" --time-zone "Europe/Madrid" \
      --uri "$uri" --http-method POST --oauth-service-account-email "$SCHED_SA"
  fi
}
# Investigación: cada lunes a las 07:40; el job decide si toca (cada 14 días).
schedule insights-research-weekly "40 7 * * 1" insights-research
# Publicación: cada hora de 8 a 22; si no hay nada Approved, termina en segundos.
schedule insights-publish-hourly "5 8-22 * * *" insights-publish

echo "Listo. JSON públicos en https://storage.googleapis.com/${BUCKET}/v1/latest.json"
echo "Prueba manual: gcloud run jobs execute insights-research --region ${REGION} --args=research,--force,--dry-run"
