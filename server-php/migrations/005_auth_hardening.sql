ALTER TABLE users ADD COLUMN pending_email TEXT NOT NULL DEFAULT '';

ALTER TABLE sessions ADD COLUMN last_seen_at TEXT;
UPDATE sessions
SET last_seen_at = COALESCE(created_at, CURRENT_TIMESTAMP)
WHERE last_seen_at IS NULL OR last_seen_at = '';

CREATE INDEX IF NOT EXISTS idx_sessions_last_seen_at ON sessions(last_seen_at);
