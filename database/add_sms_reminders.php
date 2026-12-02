<?php
/**
 * database/add_sms_reminders.php
 * ------------------------------
 * sms_reminder_log: one row per member per month that got the contribution SMS
 * reminder (includes/sms_reminders.php), so nobody gets it twice. The reminder itself
 * is off until a leader turns it on (group_settings 'sms_reminders_enabled').
 *
 * Also drops auto_reminder_logs, the table of the old reminder script
 * (actions/contribution_reminders.php, removed), when it is empty.
 *
 * Idempotent; registered in database/migrate.php.
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sms_reminders.php';

vk_rem_ensure_table($pdo);
$old = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'auto_reminder_logs'")->fetchColumn();
if ($old && (int) $pdo->query('SELECT COUNT(*) FROM auto_reminder_logs')->fetchColumn() === 0) {
    $pdo->exec('DROP TABLE auto_reminder_logs');
}
echo "SMS reminders: sms_reminder_log ready.\n";
