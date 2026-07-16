#!/usr/bin/env bash
set -euo pipefail

required=(NICHOIR_DB_HOST NICHOIR_DB_USER NICHOIR_DB_PASSWORD NICHOIR_BACKUP_SOURCE_DB NICHOIR_BACKUP_RESTORE_DB)
for name in "${required[@]}"; do
  if [ -z "${!name:-}" ]; then
    echo "Missing restore-drill variable: $name" >&2
    exit 2
  fi
done
for database_name in "$NICHOIR_BACKUP_SOURCE_DB" "$NICHOIR_BACKUP_RESTORE_DB"; do
  if ! [[ "$database_name" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Restore-drill database names may contain only letters, numbers and underscores." >&2
    exit 2
  fi
done

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-restore-drill.XXXXXX)"
trap 'rm -rf "$TMP_ROOT"' EXIT
mkdir -p "$TMP_ROOT/source-library" "$TMP_ROOT/restored-library" "$TMP_ROOT/backups"
printf 'library-restore-drill\n' > "$TMP_ROOT/source-library/probe.txt"

export MYSQL_PWD="$NICHOIR_DB_PASSWORD"
mysql --host="$NICHOIR_DB_HOST" --port="${NICHOIR_DB_PORT:-3306}" --user="$NICHOIR_DB_USER" \
  --execute="DROP DATABASE IF EXISTS \`$NICHOIR_BACKUP_SOURCE_DB\`; CREATE DATABASE \`$NICHOIR_BACKUP_SOURCE_DB\`; DROP DATABASE IF EXISTS \`$NICHOIR_BACKUP_RESTORE_DB\`; CREATE DATABASE \`$NICHOIR_BACKUP_RESTORE_DB\`;"
mysql --host="$NICHOIR_DB_HOST" --port="${NICHOIR_DB_PORT:-3306}" --user="$NICHOIR_DB_USER" \
  --database="$NICHOIR_BACKUP_SOURCE_DB" \
  --execute="CREATE TABLE restore_probe (id INT PRIMARY KEY, value_text VARCHAR(64) NOT NULL); INSERT INTO restore_probe VALUES (1, 'database-restore-drill');"
unset MYSQL_PWD

export NICHOIR_BACKUP_DIR="$TMP_ROOT/backups"
export NICHOIR_DB_NAME="$NICHOIR_BACKUP_SOURCE_DB"
export NICHOIR_LIBRARY_DIR="$TMP_ROOT/source-library"
backup_dir="$($ROOT/scripts/backup-production.sh)"

export NICHOIR_RESTORE_DIR="$backup_dir"
export NICHOIR_DB_NAME="$NICHOIR_BACKUP_RESTORE_DB"
export NICHOIR_LIBRARY_RESTORE_DIR="$TMP_ROOT/restored-library"
"$ROOT/scripts/restore-production.sh" --confirm-empty-target >/dev/null

export MYSQL_PWD="$NICHOIR_DB_PASSWORD"
restored_value="$(mysql --batch --skip-column-names \
  --host="$NICHOIR_DB_HOST" --port="${NICHOIR_DB_PORT:-3306}" --user="$NICHOIR_DB_USER" \
  --database="$NICHOIR_BACKUP_RESTORE_DB" --execute="SELECT value_text FROM restore_probe WHERE id = 1")"
unset MYSQL_PWD
if [ "$restored_value" != "database-restore-drill" ]; then
  echo "Database restore probe did not match." >&2
  exit 1
fi
cmp "$TMP_ROOT/source-library/probe.txt" "$TMP_ROOT/restored-library/probe.txt"

echo "Disposable MySQL backup/restore drill: PASS"
echo "- logical database dump restored into an empty database"
echo "- checksummed library archive restored into an empty directory"
