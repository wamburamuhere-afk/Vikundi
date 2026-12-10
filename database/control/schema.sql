-- database/control/schema.sql — the vikundi_control registry: which groups exist
-- on the shared server, where their databases are, and whether they are online.
--
-- One registry per server. Group data never lives here; each group has its own
-- database (tenants.db_name). Passwords and token secrets are not stored here
-- either: they are in /etc/vikundi/tenants/<subdomain>.php.
--
-- Safe to run more than once.

CREATE TABLE IF NOT EXISTS tenants (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subdomain     VARCHAR(30)  NOT NULL,
    name          VARCHAR(150) NOT NULL,
    db_name       VARCHAR(64)  NOT NULL,
    db_user       VARCHAR(32)  NOT NULL,
    status        ENUM('provisioning','active','suspended','archived') NOT NULL DEFAULT 'provisioning',
    is_demo       TINYINT(1)   NOT NULL DEFAULT 0,
    portal        ENUM('off','leaders','all') NOT NULL DEFAULT 'off', -- central portal access (includes/portal.php)
    features      JSON         NULL,          -- {"shares":false,...}; unlisted = on (includes/features.php)
    sms           JSON         NULL,          -- Sender ID, on/off, price, SMS bought (includes/sms_platform.php)
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    suspended_at  DATETIME     NULL,
    archived_at   DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tenants_subdomain (subdomain),
    UNIQUE KEY uq_tenants_db_name (db_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Full host names that reach a group. Every group has its subdomain's host here
-- too; production also has vikundi.bjptechnologies.co.tz, which the wildcard
-- does not cover.
CREATE TABLE IF NOT EXISTS tenant_hosts (
    host       VARCHAR(253) NOT NULL,
    tenant_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (host),
    KEY ix_tenant_hosts_tenant (tenant_id),
    CONSTRAINT fk_tenant_hosts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What each group sent each month, and BJP's NextSMS balance (bin/sms_sync.php).
CREATE TABLE IF NOT EXISTS sms_usage (
    tenant_id   INT UNSIGNED  NOT NULL,
    ym          CHAR(7)       NOT NULL,
    messages    INT UNSIGNED  NOT NULL DEFAULT 0,
    parts       INT UNSIGNED  NOT NULL DEFAULT 0,
    cost        DECIMAL(12,2) NOT NULL DEFAULT 0,
    failed      INT UNSIGNED  NOT NULL DEFAULT 0,
    updated_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, ym),
    CONSTRAINT fk_sms_usage_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_account (
    id            TINYINT UNSIGNED NOT NULL,
    balance       DECIMAL(14,2)    NULL,
    display       VARCHAR(60)      NULL,
    checked_at    DATETIME         NULL,
    error         VARCHAR(255)     NULL,
    low_alert_at  DATETIME         NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prepaid SMS: every bundle bought (and reversal), and each group's SMS sent (database/control/add_sms_purchases.sql).
CREATE TABLE IF NOT EXISTS sms_purchases (
    id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    tenant_id    INT UNSIGNED  NOT NULL,
    sms          INT           NOT NULL,             -- SMS parts bought; negative for a reversal
    amount       DECIMAL(12,2) NOT NULL,             -- TSh: sms x price
    price        DECIMAL(8,2)  NOT NULL,             -- TSh per SMS at the time
    reference    VARCHAR(100)  NOT NULL DEFAULT '',  -- e.g. the payment's receipt
    note         VARCHAR(300)  NOT NULL DEFAULT '',
    bought_on    DATE          NOT NULL,
    reverses_id  INT UNSIGNED  NULL,                 -- the purchase this reverses
    created_by   VARCHAR(60)   NOT NULL DEFAULT '',  -- super-admin who asked, or 'cli'
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_sms_purchases_tenant (tenant_id, bought_on),
    UNIQUE KEY uq_sms_purchases_reverses (reverses_id),  -- a purchase is reversed at most once
    CONSTRAINT fk_sms_purchases_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_balance (
    tenant_id   INT UNSIGNED NOT NULL,
    sent        INT UNSIGNED NOT NULL DEFAULT 0,     -- SMS parts sent since tenants.sms.count_from
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_sms_balance_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
