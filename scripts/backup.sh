#!/usr/bin/env bash
# Nightly backup of the live site: database and uploaded files. Keeps 14 days here; copy the folder somewhere else as well.
set -euo pipefail
cd "$(dirname "$0")/.."
dir="${BACKUP_DIR:-./backups}"; stamp=$(date +%Y%m%d-%H%M%S)
dc="docker compose -f docker-compose.prod.yml --env-file .env.production"
mkdir -p "$dir"
$dc exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -Fc "$POSTGRES_DB"' > "$dir/db-$stamp.dump.part"
mv "$dir/db-$stamp.dump.part" "$dir/db-$stamp.dump"
$dc exec -T api tar -C storage/app -czf - . > "$dir/files-$stamp.tar.gz"
[ -s "$dir/db-$stamp.dump" ] || { echo "Backup is empty" >&2; exit 1; }
find "$dir" \( -name 'db-*.dump' -o -name 'files-*.tar.gz' \) -mtime +14 -delete
echo "Saved $dir/db-$stamp.dump and $dir/files-$stamp.tar.gz"
