-- HNK Web Studio — MySQL schema (Hostinger)
--
-- Import via hPanel -> Databases -> phpMyAdmin -> Import, or:
--   mysql -u USER -p DBNAME < schema.mysql.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name            VARCHAR(100)  NOT NULL,
    email           VARCHAR(190)  NOT NULL,
    password_hash   VARCHAR(255)  NOT NULL,
    role            ENUM('user','admin') NOT NULL DEFAULT 'user',
    device_limit    INT UNSIGNED  NOT NULL DEFAULT 1,
    plan_code       VARCHAR(20)   NULL,
    plan_expires_at DATETIME      NULL,
    created_at      DATETIME      NOT NULL,
    updated_at      DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- id holds sha256(token); the raw token only ever lives in the user's cookie,
-- so a database leak cannot be replayed as a login.
CREATE TABLE IF NOT EXISTS sessions (
    id           CHAR(64)     NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    device_id    VARCHAR(64)  NOT NULL,
    ip           VARCHAR(45)      NULL,
    user_agent   VARCHAR(255)     NULL,
    created_at   DATETIME     NOT NULL,
    last_seen_at DATETIME     NOT NULL,
    expires_at   DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sessions_user (user_id),
    KEY idx_sessions_expires (expires_at),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per seat the account has claimed. device_limit on users caps how
-- many rows may exist; buying extra devices raises that number.
CREATE TABLE IF NOT EXISTS devices (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    device_id     VARCHAR(64)  NOT NULL,
    label         VARCHAR(100)     NULL,
    first_seen_at DATETIME     NOT NULL,
    last_seen_at  DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_devices_user_device (user_id, device_id),
    CONSTRAINT fk_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plans (
    code       VARCHAR(20)  NOT NULL,
    name       VARCHAR(50)  NOT NULL,
    months     INT UNSIGNED NOT NULL,
    price_mmk  INT UNSIGNED NOT NULL,
    sort_order INT          NOT NULL DEFAULT 0,
    active     TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_requests (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NOT NULL,
    kind         ENUM('plan','device') NOT NULL DEFAULT 'plan',
    plan_code    VARCHAR(20)      NULL,
    device_qty   INT UNSIGNED     NULL,
    txn_last6    VARCHAR(6)   NOT NULL,
    receipt_path VARCHAR(255) NOT NULL,
    receipt_mime VARCHAR(60)  NOT NULL,
    status       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_note   TEXT             NULL,
    reviewed_by  INT UNSIGNED     NULL,
    reviewed_at  DATETIME         NULL,
    created_at   DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_pr_status (status),
    KEY idx_pr_user (user_id),
    CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket     VARCHAR(190) NOT NULL,
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_rl_bucket (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the three tiers. Adjust price_mmk to your real pricing.
INSERT INTO plans (code, name, months, price_mmk, sort_order, active) VALUES
    ('p1', '1 Month',  1,  30000, 1, 1),
    ('p3', '3 Months', 3,  80000, 2, 1),
    ('p6', '6 Months', 6, 150000, 3, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), months = VALUES(months);
