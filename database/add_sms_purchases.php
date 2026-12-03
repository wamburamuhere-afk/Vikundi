<?php
/**
 * database/add_sms_purchases.php
 * ------------------------------
 * sms_purchases: the group's copy of the SMS bundles it bought from BJP (prepaid SMS,
 * includes/sms_platform.php). The registry holds the real record; bin/sms_sync.php
 * copies each group's rows here, and the SMS page shows them.
 *
 * Idempotent; registered in database/migrate.php.
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sms_platform.php';

vk_sms_ensure_purchases_table($pdo);
echo "SMS purchases: sms_purchases ready.\n";
