#!/usr/bin/env bash
set -euo pipefail
umask 077

: "${BACKUP_BUCKET:?Set the off-site S3 bucket name}"
: "${BACKUP_AGE_RECIPIENT:?Set the approved age public recipient}"
: "${BACKUP_KMS_KEY_ARN:?Set the off-site bucket KMS key ARN}"

compose_file="${COMPOSE_FILE:-compose.production.yaml}"
compose_env_file="${COMPOSE_ENV_FILE:-.env}"
compose() { docker compose --env-file "$compose_env_file" -f "$compose_file" "$@"; }
timestamp="${BACKUP_RUN_ID:-$(date -u +%Y%m%dT%H%M%SZ)}"
if [[ ! "$timestamp" =~ ^[0-9]{8}T[0-9]{6}Z$ ]]; then echo 'BACKUP_RUN_ID must be a UTC timestamp.' >&2; exit 2; fi
tmp="$(mktemp -d)"
record_run() {
  result="$1"
  if compose exec -T api php artisan list --raw 2>/dev/null | grep -qx 'backups:record-run'; then
    compose exec -T api php artisan backups:record-run "$timestamp" "$result"
  else
    echo "Backup run $timestamp completed before backup-status schema support; deployment will record it after migration." >&2
  fi
}
record_failure() {
  status=$?
  trap - EXIT
  if (( status != 0 )); then
    record_run failed >/dev/null 2>&1 || true
  fi
  rm -rf -- "$tmp"
  exit "$status"
}
trap record_failure EXIT
encrypted="$tmp/vanora-${timestamp}.dump.age"
media_archive="$tmp/vanora-media-${timestamp}.tar.gz.age"

compose exec -T postgres sh -lc \
  'pg_dump --format=custom --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$POSTGRES_DB"' \
  | age --recipient "$BACKUP_AGE_RECIPIENT" --output "$encrypted" -
test -s "$encrypted"
sha256sum "$encrypted" > "$encrypted.sha256"

key="vanora/postgres/${timestamp}/$(basename "$encrypted")"
aws s3 cp "$encrypted" "s3://${BACKUP_BUCKET}/${key}" --sse aws:kms --sse-kms-key-id "$BACKUP_KMS_KEY_ARN" --only-show-errors
aws s3 cp "$encrypted.sha256" "s3://${BACKUP_BUCKET}/${key}.sha256" --sse aws:kms --sse-kms-key-id "$BACKUP_KMS_KEY_ARN" --only-show-errors
aws s3api head-object --bucket "$BACKUP_BUCKET" --key "$key" >/dev/null
compose exec -T api tar -C /var/www/html/apps/api/storage/app -czf - private public \
  | age --recipient "$BACKUP_AGE_RECIPIENT" --output "$media_archive" -
test -s "$media_archive"
sha256sum "$media_archive" > "$media_archive.sha256"
media_key="vanora/media/${timestamp}/$(basename "$media_archive")"
aws s3 cp "$media_archive" "s3://${BACKUP_BUCKET}/${media_key}" --sse aws:kms --sse-kms-key-id "$BACKUP_KMS_KEY_ARN" --only-show-errors
aws s3 cp "$media_archive.sha256" "s3://${BACKUP_BUCKET}/${media_key}.sha256" --sse aws:kms --sse-kms-key-id "$BACKUP_KMS_KEY_ARN" --only-show-errors
aws s3api head-object --bucket "$BACKUP_BUCKET" --key "$media_key" >/dev/null
record_run success
printf 'Encrypted database and media backups uploaded to approved off-site storage for %s.\n' "$timestamp"
