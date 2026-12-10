-- database/control/add_portal.sql — the central portal's phone directory
-- (includes/portal.php, bin/portal_sync.php). Run once as MySQL root:
--
--   mysql -u root -p vikundi_control < database/control/add_portal.sql
--
-- Safe to run more than once. Changes no existing data.
--
--   portal_directory   per phone, the groups that person can be logged into:
--                      group + user_id + name + role only. No money, no member
--                      records. Filled by bin/portal_sync.php (as the provisioner)
--                      from each group's active logins; a phone shared by several
--                      logins in one group is left out for that group.

CREATE TABLE IF NOT EXISTS portal_directory (
    phone      CHAR(12)     NOT NULL,             -- 2557XXXXXXXX (vk_portal_phone)
    tenant_id  INT UNSIGNED NOT NULL,
    user_id    INT          NOT NULL,             -- users.user_id in that group
    name       VARCHAR(150) NOT NULL DEFAULT '',
    role       VARCHAR(60)  NOT NULL DEFAULT '',
    synced_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (phone, tenant_id),
    KEY ix_portal_directory_tenant (tenant_id),
    CONSTRAINT fk_portal_directory_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The worker refreshes it; nobody else writes it.
GRANT SELECT, INSERT, UPDATE, DELETE ON vikundi_control.portal_directory TO 'vikundi_prov'@'localhost';
