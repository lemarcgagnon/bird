#!/usr/bin/env bash
set -euo pipefail

required=(NICHOIR_BACKUP_DIR NICHOIR_DB_HOST NICHOIR_DB_NAME NICHOIR_DB_USER NICHOIR_DB_PASSWORD NICHOIR_LIBRARY_DIR)
for name in "${required[@]}"; do
  if [ -z "${!name:-}" ]; then
    echo "Missing required backup variable: $name" >&2
    exit 2
  fi
done
if ! [[ "$NICHOIR_DB_NAME" =~ ^[A-Za-z0-9_]+$ ]]; then
  echo "NICHOIR_DB_NAME contains unsupported characters." >&2
  exit 2
fi
if [ ! -d "$NICHOIR_LIBRARY_DIR" ]; then
  echo "Library directory does not exist: $NICHOIR_LIBRARY_DIR" >&2
  exit 2
fi
for command_name in mysqldump tar sha256sum; do
  command -v "$command_name" >/dev/null || {
    echo "Required backup command is missing: $command_name" >&2
    exit 2
  }
done

timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
destination="${NICHOIR_BACKUP_DIR%/}/nichoir-${timestamp}"
if [ -e "$destination" ]; then
  echo "Refusing to overwrite backup: $destination" >&2
  exit 1
fi
mkdir -p "$destination"
chmod 0700 "$destination"

export MYSQL_PWD="$NICHOIR_DB_PASSWORD"
mysqldump \
  --host="$NICHOIR_DB_HOST" \
  --port="${NICHOIR_DB_PORT:-3306}" \
  --user="$NICHOIR_DB_USER" \
  --single-transaction \
  --quick \
  --triggers \
  --no-tablespaces \
  --default-character-set=utf8mb4 \
  "$NICHOIR_DB_NAME" > "$destination/database.sql"
unset MYSQL_PWD

tar -C "$NICHOIR_LIBRARY_DIR" -czf "$destination/library.tar.gz" .
(
  cd "$destination"
  sha256sum database.sql library.tar.gz > SHA256SUMS
)
chmod 0600 "$destination/database.sql" "$destination/library.tar.gz" "$destination/SHA256SUMS"

echo "$destination"
