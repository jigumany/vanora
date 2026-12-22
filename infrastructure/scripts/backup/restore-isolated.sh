#!/usr/bin/env bash
set -euo pipefail
umask 077

: "${AGE_IDENTITY_FILE:?Set AGE_IDENTITY_FILE to an approved private identity file}"
backup="${1:?Usage: restore-isolated.sh encrypted-backup.dump.age}"
media_backup="${2:-}"
test -r "$backup"
test -r "$AGE_IDENTITY_FILE"
if [ -n "$media_backup" ]; then test -r "$media_backup"; fi

container="vanora-restore-$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')"
restore_created=0
restore_password="$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')"
cleanup() { if (( restore_created )); then docker rm -f "$container" >/dev/null 2>&1 || true; fi; }
trap cleanup EXIT

docker run --detach --network none --tmpfs '/var/lib/postgresql/data:rw,nosuid,size=1g' --name "$container" \
  --env POSTGRES_PASSWORD="$restore_password" \
  postgis/postgis:17-3.5 >/dev/null
restore_created=1
for attempt in $(seq 1 60); do
  if docker exec "$container" pg_isready -U postgres >/dev/null 2>&1; then break; fi
  if [ "$attempt" -eq 60 ]; then echo 'Isolated PostgreSQL did not become ready.' >&2; exit 1; fi
  sleep 2
done

age --decrypt --identity "$AGE_IDENTITY_FILE" "$backup" \
  | docker exec -i "$container" pg_restore --exit-on-error --no-owner --no-acl --username postgres --dbname postgres
if [ -n "$media_backup" ]; then
  docker exec "$container" mkdir -p /tmp/restore-media
  age --decrypt --identity "$AGE_IDENTITY_FILE" "$media_backup" \
    | docker exec -i "$container" tar -xzf - -C /tmp/restore-media
  docker exec "$container" sh -lc '
    psql --username postgres --dbname postgres --tuples-only --no-align --command "
      SELECT '\''private/compliance/'\'' || storage_key FROM compliance_documents
      UNION SELECT '\''private/intelligence/'\'' || original_storage_key FROM quote_request_images WHERE original_storage_key IS NOT NULL
      UNION SELECT '\''private/intelligence/'\'' || prepared_storage_key FROM quote_request_images WHERE prepared_storage_key IS NOT NULL
      UNION SELECT '\''private/intelligence/'\'' || thumbnail_storage_key FROM quote_request_images WHERE thumbnail_storage_key IS NOT NULL
      UNION SELECT '\''private/website/'\'' || storage_key FROM organisation_website_media
    " | while IFS= read -r path; do test -f "/tmp/restore-media/$path" || { echo "Missing restored private media object." >&2; exit 1; }; done
  '
  media_file_count="$(docker exec "$container" sh -lc 'find /tmp/restore-media -type f | wc -l')"
  test "${media_file_count:-0}" -gt 0
else
  echo 'Media backup not supplied; database-only restore checked.' >&2
fi
migration_count="$(docker exec "$container" psql --username postgres --dbname postgres --tuples-only --no-align --command 'SELECT COUNT(*) FROM migrations')"
test "${migration_count:-0}" -gt 0
printf 'Isolated restore succeeded; restored migration records: %s; media files: %s\n' "$migration_count" "${media_file_count:-not supplied}"
