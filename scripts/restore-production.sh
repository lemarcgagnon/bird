#!/usr/bin/env bash
set -euo pipefail

if [ "${1:-}" != "--confirm-empty-target" ]; then
  echo "Usage: $0 --confirm-empty-target" >&2
  echo "The target database and library directory must both be empty." >&2
  exit 2
fi

required=(NICHOIR_RESTORE_DIR NICHOIR_DB_HOST NICHOIR_DB_NAME NICHOIR_DB_USER NICHOIR_DB_PASSWORD NICHOIR_LIBRARY_RESTORE_DIR)
for name in "${required[@]}"; do
  if [ -z "${!name:-}" ]; then
    echo "Missing required restore variable: $name" >&2
    exit 2
  fi
done
if ! [[ "$NICHOIR_DB_NAME" =~ ^[A-Za-z0-9_]+$ ]]; then
  echo "NICHOIR_DB_NAME contains unsupported characters." >&2
  exit 2
fi
for file in database.sql library.tar.gz SHA256SUMS; do
  if [ ! -s "${NICHOIR_RESTORE_DIR%/}/$file" ]; then
    echo "Restore input is missing or empty: $file" >&2
    exit 2
  fi
done
for command_name in mysql tar sha256sum; do
  command -v "$command_name" >/dev/null || {
    echo "Required restore command is missing: $command_name" >&2
    exit 2
  }
done

(
  cd "$NICHOIR_RESTORE_DIR"
  sha256sum --check SHA256SUMS
)
if tar -tzf "$NICHOIR_RESTORE_DIR/library.tar.gz" | grep -Eq '(^|/)\.\.(/|$)|^/'; then
  echo "Library archive contains an unsafe path." >&2
  exit 1
fi

export MYSQL_PWD="$NICHOIR_DB_PASSWORD"
table_count="$(mysql \
  --batch --skip-column-names \
  --host="$NICHOIR_DB_HOST" \
  --port="${NICHOIR_DB_PORT:-3306}" \
  --user="$NICHOIR_DB_USER" \
  --database="$NICHOIR_DB_NAME" \
  --execute="SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")"
if [ "$table_count" != "0" ]; then
  unset MYSQL_PWD
  echo "Refusing to restore into non-empty database $NICHOIR_DB_NAME." >&2
  exit 1
fi
mysql \
  --host="$NICHOIR_DB_HOST" \
  --port="${NICHOIR_DB_PORT:-3306}" \
  --user="$NICHOIR_DB_USER" \
  --database="$NICHOIR_DB_NAME" < "$NICHOIR_RESTORE_DIR/database.sql"
unset MYSQL_PWD

mkdir -p "$NICHOIR_LIBRARY_RESTORE_DIR"
if find "$NICHOIR_LIBRARY_RESTORE_DIR" -mindepth 1 -print -quit | grep -q .; then
  echo "Refusing to restore into non-empty library directory." >&2
  exit 1
fi
tar -C "$NICHOIR_LIBRARY_RESTORE_DIR" -xzf "$NICHOIR_RESTORE_DIR/library.tar.gz"

echo "Restore completed into empty database and library targets."
