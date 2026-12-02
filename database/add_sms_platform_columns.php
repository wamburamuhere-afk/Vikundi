<?php
/**
 * database/add_sms_platform_columns.php
 * -------------------------------------
 * sms_logs gets what sending through BJP's NextSMS account needs
 * (includes/sms_platform.php):
 *
 *   charge              DECIMAL(10,2) — what the group is charged (parts x price per part)
 *   provider_message_id VARCHAR(32)   — NextSMS's message id (64-bit, kept as text)
 *   delivery            VARCHAR(40)   — DELIVERED / UNDELIVERABLE / EXPIRED … from the report
 *   delivered_at        DATETIME      — when the report says it was done
 *   index on provider_message_id, for the delivery reports (bin/sms_sync.php)
 *
 * Creates sms_logs first when a group has never sent an SMS. Idempotent; registered in
 * database/migrate.php.
 *
 * Run manually:  php database/add_sms_platform_columns.php
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sms_helper.php'; // sms_ensure_logs_table()

sms_ensure_logs_table($pdo);

$colExists = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs' AND COLUMN_NAME = ?");
$added = [];
foreach ([
    'charge'              => 'DECIMAL(10,2) NULL DEFAULT NULL AFTER segments',
    'provider_message_id' => 'VARCHAR(32) NULL DEFAULT NULL AFTER charge',
    'delivery'            => 'VARCHAR(40) NULL DEFAULT NULL AFTER provider_message_id',
    'delivered_at'        => 'DATETIME NULL DEFAULT NULL AFTER delivery',
] as $col => $def) {
    $colExists->execute([$col]);
    if ((int) $colExists->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `sms_logs` ADD COLUMN `$col` $def");
        $added[] = $col;
    }
}
$idx = $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs' AND INDEX_NAME = 'idx_sms_logs_msgid'")->fetchColumn();
if ((int) $idx === 0) {
    $pdo->exec("ALTER TABLE `sms_logs` ADD INDEX `idx_sms_logs_msgid` (`provider_message_id`)");
    $added[] = 'idx_sms_logs_msgid';
}

echo 'SMS platform columns: ' . ($added ? 'added ' . implode(', ', $added) : 'no changes — already in sync') . ".\n";
