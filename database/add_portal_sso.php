<?php
/**
 * database/add_portal_sso.php
 * ---------------------------
 * portal_sso_used: the portal tickets this group has already accepted, so each
 * works once (sso.php, includes/portal.php). Idempotent; registered in migrate.php.
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/portal.php';

echo 'Portal SSO: ' . (vk_portal_ensure_used_table($pdo) ? 'created portal_sso_used' : 'already in place') . ".\n";
