-- database/control/add_portal_site.sql — the central portal site (portal/, includes/portal.php).
-- Run once as MySQL root, AFTER the portal's MySQL user exists:
--
--   CREATE USER 'vikundi_portal'@'localhost' IDENTIFIED BY '<long random password>';
--   mysql -u root -p vikundi_control < database/control/add_portal_site.sql
--
-- Safe to run more than once. Changes no existing data.
--
-- 1. tenants.portal        who may use the portal for that group: off (default) | leaders | all
--                          (bin/provision_tenant.php --portal=<g> --access=…)
-- 2. portal_accounts       one per phone: the ONE portal password (bcrypt), lockout
-- 3. portal_codes          SMS codes for first setup and forgotten passwords (hashed, 10 minutes)
-- 4. portal_audit          sign-ins, codes sent, groups opened (also the rate limits)
-- 5. vikundi_portal        the portal site's login: reads the directory and group names,
--                          keeps its own accounts/codes/audit. Nothing else.

SET @vk_has := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'portal');
SET @vk_sql := IF(@vk_has = 0, "ALTER TABLE tenants ADD COLUMN portal ENUM('off','leaders','all') NOT NULL DEFAULT 'off' AFTER is_demo", 'DO 0');
PREPARE vk_stmt FROM @vk_sql;
EXECUTE vk_stmt;
DEALLOCATE PREPARE vk_stmt;

CREATE TABLE IF NOT EXISTS portal_accounts (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    phone            CHAR(12)     NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    failed_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until     DATETIME     NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    password_set_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at    DATETIME     NULL,
    last_login_ip    VARCHAR(45)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_portal_accounts_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_codes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    phone       CHAR(12)     NOT NULL,
    purpose     ENUM('setup','reset') NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL,
    ip          VARCHAR(45)  NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_portal_codes_phone (phone, created_at),
    KEY ix_portal_codes_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_audit (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    phone       CHAR(12)     NULL,
    event       VARCHAR(40)  NOT NULL,     -- login, login_failed, code_sent, code_failed, password_set, open_group, ...
    detail      VARCHAR(255) NULL,
    ip          VARCHAR(45)  NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_portal_audit_ip (ip, event, created_at),
    KEY ix_portal_audit_phone (phone, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

GRANT SELECT (id, subdomain, name, status, portal) ON vikundi_control.tenants TO 'vikundi_portal'@'localhost';
GRANT SELECT ON vikundi_control.portal_directory TO 'vikundi_portal'@'localhost';
GRANT SELECT, INSERT, UPDATE ON vikundi_control.portal_accounts TO 'vikundi_portal'@'localhost';
GRANT SELECT, INSERT, UPDATE ON vikundi_control.portal_codes TO 'vikundi_portal'@'localhost';
GRANT SELECT, INSERT ON vikundi_control.portal_audit TO 'vikundi_portal'@'localhost';
