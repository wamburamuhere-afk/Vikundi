-- database/control/add_sms_purchases.sql — prepaid SMS bundles (includes/sms_platform.php).
-- Run once as MySQL root on a registry made before this change:
--
--   mysql -u root -p vikundi_control < database/control/add_sms_purchases.sql
--
-- Safe to run more than once. Changes no existing data.
--
--   sms_purchases   every SMS bundle a group bought from BJP, and every correction
--                   (a reversal: a negative row pointing at the one it cancels).
--                   Written by the worker (bin/provision_tenant.php --sms=<g> --buy / --reverse);
--                   tenants.sms.bought is the running total.
--   sms_balance     what each group has sent since its count started, for the panel
--                   (bin/sms_sync.php)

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

-- The panel reads them; the worker (the provisioner login) writes them. Purchases are
-- never updated or deleted: a mistake is corrected with a reversal.
GRANT SELECT ON vikundi_control.sms_purchases TO 'vikundi_admin'@'localhost';
GRANT SELECT ON vikundi_control.sms_balance   TO 'vikundi_admin'@'localhost';
GRANT SELECT, INSERT ON vikundi_control.sms_purchases         TO 'vikundi_prov'@'localhost';
GRANT SELECT, INSERT, UPDATE ON vikundi_control.sms_balance   TO 'vikundi_prov'@'localhost';
