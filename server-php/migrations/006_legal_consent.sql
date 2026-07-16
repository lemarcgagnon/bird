CREATE TABLE IF NOT EXISTS legal_consents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    policy_version TEXT NOT NULL,
    document_set TEXT NOT NULL DEFAULT 'terms_privacy',
    accepted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_legal_consents_user_id ON legal_consents(user_id);
