-- Local development mirror of schema.mysql.sql.
-- SQLite has no ENUM and no AUTO_INCREMENT keyword, so the types differ; the
-- column names and semantics are identical, which is what the PHP relies on.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    name            TEXT NOT NULL,
    email           TEXT NOT NULL UNIQUE,
    password_hash   TEXT NOT NULL,
    role            TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('user','admin')),
    device_limit    INTEGER NOT NULL DEFAULT 1,
    plan_code       TEXT,
    plan_expires_at TEXT,
    created_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS sessions (
    id           TEXT PRIMARY KEY,
    user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    device_id    TEXT NOT NULL,
    ip           TEXT,
    user_agent   TEXT,
    created_at   TEXT NOT NULL,
    last_seen_at TEXT NOT NULL,
    expires_at   TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_sessions_user ON sessions (user_id);

CREATE TABLE IF NOT EXISTS devices (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id       INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    device_id     TEXT NOT NULL,
    label         TEXT,
    first_seen_at TEXT NOT NULL,
    last_seen_at  TEXT NOT NULL,
    UNIQUE (user_id, device_id)
);

CREATE TABLE IF NOT EXISTS plans (
    code       TEXT PRIMARY KEY,
    name       TEXT NOT NULL,
    months     INTEGER NOT NULL,
    price_mmk  INTEGER NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    active     INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS purchase_requests (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    kind         TEXT NOT NULL DEFAULT 'plan' CHECK (kind IN ('plan','device')),
    plan_code    TEXT,
    device_qty   INTEGER,
    txn_last6    TEXT NOT NULL,
    receipt_path TEXT NOT NULL,
    receipt_mime TEXT NOT NULL,
    status       TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
    admin_note   TEXT,
    reviewed_by  INTEGER,
    reviewed_at  TEXT,
    created_at   TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_pr_status ON purchase_requests (status);

CREATE TABLE IF NOT EXISTS rate_limits (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    bucket     TEXT NOT NULL,
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rl_bucket ON rate_limits (bucket, created_at);

INSERT OR REPLACE INTO plans (code, name, months, price_mmk, sort_order, active) VALUES
    ('p1', '1 Month',  1,  30000, 1, 1),
    ('p3', '3 Months', 3,  80000, 2, 1),
    ('p6', '6 Months', 6, 150000, 3, 1);
