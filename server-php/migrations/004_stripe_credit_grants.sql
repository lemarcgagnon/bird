CREATE TABLE IF NOT EXISTS stripe_credit_grants (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  source_type TEXT NOT NULL,
  stripe_object_id TEXT NOT NULL,
  plan TEXT NOT NULL DEFAULT '',
  credits INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(source_type, stripe_object_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_stripe_credit_grants_user_id ON stripe_credit_grants(user_id);
