#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

: "${APP_ENV_FILE:?Set APP_ENV_FILE to the protected production environment file}"
: "${VANORA_RELEASE:?Set VANORA_RELEASE to the immutable release tag}"
: "${VANORA_API_IMAGE:?Set VANORA_API_IMAGE to the approved registry repository}"
: "${VANORA_WEB_IMAGE:?Set VANORA_WEB_IMAGE to the approved registry repository}"
compose_file="${COMPOSE_FILE:-compose.production.yaml}"
compose() { docker compose --env-file "$APP_ENV_FILE" -f "$compose_file" "$@"; }
backup_run_id="$(date -u +%Y%m%dT%H%M%SZ)"

if [[ ! "$VANORA_RELEASE" =~ ^[a-f0-9]{40}$ ]]; then
  echo 'VANORA_RELEASE must be the checked-out 40-character Git commit SHA.' >&2
  exit 2
fi
if [[ -n "${PREVIOUS_RELEASE:-}" && ! "$PREVIOUS_RELEASE" =~ ^[a-f0-9]{40}$ ]]; then
  echo 'PREVIOUS_RELEASE must be the previously approved 40-character Git commit SHA.' >&2
  exit 2
fi
if [[ ! -r "$APP_ENV_FILE" ]]; then echo 'Production environment file is not readable.' >&2; exit 2; fi
backup_env_file="${BACKUP_ENV_FILE:-/etc/vanora/backup.env}"
if [[ ! -r "$backup_env_file" ]]; then echo 'Encrypted off-site backup configuration is not readable.' >&2; exit 2; fi
# This file is root-owned and group-readable by the deployment account. Keep
# its values shell-compatible and never place it in the source release tree.
set -a
# shellcheck disable=SC1090
source "$backup_env_file"
set +a

deploy_failed() {
  status=$?
  if (( status != 0 )) && [[ -n "${PREVIOUS_RELEASE:-}" ]]; then
    echo 'Deployment failed; restoring prior application image references without changing database schema.' >&2
    VANORA_RELEASE="$PREVIOUS_RELEASE" compose up -d --no-deps api web horizon scheduler nginx caddy || true
  fi
  exit "$status"
}
trap deploy_failed EXIT

compose config --quiet
compose pull api web caddy
compose up -d postgres redis clamav
for attempt in $(seq 1 60); do
  if compose exec -T postgres pg_isready >/dev/null 2>&1; then break; fi
  if [[ "$attempt" -eq 60 ]]; then echo 'Database dependency did not become ready.' >&2; exit 1; fi
  sleep 2
done
application_schema_exists="$(compose exec -T postgres sh -c "psql -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\" -Atqc \"SELECT count(*) FROM information_schema.tables WHERE table_schema='public' AND table_name='migrations'\"")"
if [[ "$application_schema_exists" == "1" ]]; then
  BACKUP_RUN_ID="$backup_run_id" COMPOSE_FILE="$compose_file" COMPOSE_ENV_FILE="$APP_ENV_FILE" bash infrastructure/scripts/backup/backup-postgres.sh
else
  echo 'Initial deployment: no application migration schema exists, so the pre-migration backup is not applicable.'
fi
compose run --rm api php artisan migrate --force
if [[ "$application_schema_exists" == "1" ]]; then
  compose run --rm --no-deps api php artisan backups:record-run "$backup_run_id" success
fi
compose up -d api web horizon scheduler nginx caddy
for attempt in $(seq 1 60); do
  if compose exec -T api php artisan vanora:check-readiness >/dev/null 2>&1; then break; fi
  if [[ "$attempt" -eq 60 ]]; then echo 'Application readiness check failed.' >&2; exit 1; fi
  sleep 5
done
current_link="${VANORA_CURRENT_LINK:-/opt/vanora/current}"
release_directory="$(pwd -P)"
next_link="${current_link}.next"
rm -f -- "$next_link"
ln -s -- "$release_directory" "$next_link"
mv -Tf -- "$next_link" "$current_link"
echo "Release $VANORA_RELEASE is ready. Review the public HTTPS smoke check and deployment record before closing approval."
trap - EXIT
