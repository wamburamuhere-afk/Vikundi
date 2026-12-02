-- database/control/add_sms.sql — SMS through BJP's NextSMS account (includes/sms_platform.php).
-- Run once as MySQL root on a registry made before this change:
--
--   sudo mysql vikundi_control < database/control/add_sms.sql
--
-- Safe to run more than once. Changes no existing data.
--
--   tenants.sms          each group's SMS settings: approved Sender ID, on/off, monthly limit,
--                        price per SMS part, and its latest Sender ID request (JSON)
--   sms_usage            what each group sent each month, for the panel (bin/sms_sync.php)
--   sms_account          BJP's NextSMS balance, as last checked (bin/sms_sync.php)
--   provision_requests   the panel may ask for 'sms' changes

SET @vk_has := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'sms');
SET @vk_sql := IF(@vk_has = 0, 'ALTER TABLE tenants ADD COLUMN sms JSON NULL AFTER features', 'DO 0');
PREPARE vk_stmt FROM @vk_sql;
EXECUTE vk_stmt;
DEALLOCATE PREPARE vk_stmt;

CREATE TABLE IF NOT EXISTS sms_usage (
    tenant_id   INT UNSIGNED  NOT NULL,
    ym          CHAR(7)       NOT NULL,             -- 2026-12
    messages    INT UNSIGNED  NOT NULL DEFAULT 0,   -- sent
    parts       INT UNSIGNED  NOT NULL DEFAULT 0,   -- SMS parts sent (what the limit counts)
    cost        DECIMAL(12,2) NOT NULL DEFAULT 0,   -- what the group is charged, TSh
    failed      INT UNSIGNED  NOT NULL DEFAULT 0,
    updated_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, ym),
    CONSTRAINT fk_sms_usage_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_account (
    id            TINYINT UNSIGNED NOT NULL,        -- always 1
    balance       DECIMAL(14,2)    NULL,
    display       VARCHAR(60)      NULL,
    checked_at    DATETIME         NULL,
    error         VARCHAR(255)     NULL,
    low_alert_at  DATETIME         NULL,            -- the last low-balance email
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE provision_requests
    MODIFY action ENUM('create','suspend','resume','archive','cert','features','clear_demo','sms') NOT NULL;

-- The panel reads them; the worker (the provisioner login) writes them.
GRANT SELECT ON vikundi_control.sms_usage   TO 'vikundi_admin'@'localhost';
GRANT SELECT ON vikundi_control.sms_account TO 'vikundi_admin'@'localhost';
GRANT SELECT, INSERT, UPDATE ON vikundi_control.sms_usage   TO 'vikundi_prov'@'localhost';
GRANT SELECT, INSERT, UPDATE ON vikundi_control.sms_account TO 'vikundi_prov'@'localhost';
