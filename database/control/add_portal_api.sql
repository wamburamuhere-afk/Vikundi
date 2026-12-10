-- database/control/add_portal_api.sql — the central portal's app API (portal/src/api.php).
-- Run once as MySQL root, after add_portal_site.sql:
--
--   sudo mysql -u root -p vikundi_control < database/control/add_portal_api.sql
--
-- Safe to run more than once. Changes no existing data.
--
-- portal_api_tokens   the app's sign-ins to the portal (opaque random tokens, stored
--                     only as sha256), and the short setup tokens that let someone
--                     set a password after an SMS code. Signing out, or setting a new
--                     password, revokes them.

CREATE TABLE IF NOT EXISTS portal_api_tokens (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind          ENUM('setup','session') NOT NULL,   -- setup: after an SMS code, to set a password (15 min, once); session: a signed-in app
    token_hash    CHAR(64)     NOT NULL,             -- sha256 of the token; the token itself is never stored
    phone         CHAR(12)     NOT NULL,
    account_id    INT UNSIGNED NULL,                 -- NULL for a setup token before the first password
    purpose       ENUM('setup','reset') NULL,     -- for setup tokens
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  DATETIME     NULL,
    expires_at    DATETIME     NOT NULL,             -- setup: 15 min; session: 30 days idle (moves on use), never past 90 days
    revoked_at    DATETIME     NULL,
    device        VARCHAR(120) NULL,
    ip            VARCHAR(45)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_portal_api_tokens_hash (token_hash),
    KEY ix_portal_api_tokens_account (account_id, revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

GRANT SELECT, INSERT, UPDATE ON vikundi_control.portal_api_tokens TO 'vikundi_portal'@'localhost';
