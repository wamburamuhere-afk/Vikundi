<?php
/**
 * database/migrate.php
 * --------------------
 * One entrypoint that runs every idempotent migration in order. Safe to run on
 * every deploy — each migration only changes what is missing.
 *
 * This is what keeps the production database in step with the code. The deploy
 * workflow calls it after `git pull` (see .github/workflows/deploy.yml).
 *
 * Run manually:  php database/migrate.php
 */

require_once __DIR__ . '/../includes/config.php'; // provides $pdo for the included migrations

$migrations = [
    'sync_schema.php',              // create any base tables missing on the target DB
    'sync_workflow_columns.php',    // add review/approve columns + widen status enums
    'add_parent_detail_columns.php',// parent structured name + 6-field location + photo (registration PR-B)
    'add_guarantor_detail_columns.php', // guarantor member link + 6-field location (registration PR-C)
    'add_spouse_photo_column.php',   // optional spouse passport photo
    'create_meetings_tables.php',   // meetings + attendance tables + 'meetings' permission (before role seed)
    'add_fines_status_and_permission.php', // fines 'waived' status + 'manage_fines' permission (before role seed)
    'create_voting_tables.php',     // voting tables + 'voting'/'manage_voting' permissions (before role seed)
    'grant_voting_permission.php',  // backfill 'voting' (view) for Secretary/Treasurer, same gap manage_voting already covered
    'add_contributions_permission.php', // register 'manage_contributions' (the code has always gated on it; the row never existed)
    'create_vicoba_dividend_tables.php', // dividend runs + lines, and the 'dividends' permission (before role seed)
    'add_core_page_permissions.php', // the eleven everyday page keys that only ever came from the original SQL dump (absent on a fresh install; before role seed)
    'add_death_expenses_permission.php', // register 'death_expenses' where missing (mirrored from 'expenses'); no-op where the key exists (before role seed)
    'add_loan_permissions.php',     // register 'approve_loan' / 'disburse_loan' (absent on a fresh install) + leadership grants (before role seed)
    'seed_vicoba_roles.php',        // the four VICOBA system roles + remove BMS roles
    'add_transaction_fields.php',   // contributions.receipt_number + account (Transactions form)
    'fix_death_expense_schema.php', // widen deceased_type, add 'dormant' + customers.is_active
    'ai_assistant_setup.php',       // AI tables, prompts and permissions
    'add_member_expense_column.php',// general_expenses.member_id (per-member vs whole-org expense)
    'add_document_relation_columns.php', // documents.related_type/related_id (attach docs to a record)
    'add_meeting_id_to_fines.php',   // fines.meeting_id (meeting absence fines)
    'grant_meetings_to_leadership.php', // backfill 'meetings' grant for Secretary/Treasurer on existing DBs
    'add_registration_number.php',   // customers.registration_number (leadership-assigned)
    'add_contributions_indexes.php', // indexes for the server-side Transactions DataTable
    'create_authored_documents_table.php', // in-system letters/contracts + 'manage_documents' permission
    'add_signed_to_workflow_signatures.php', // 'signed' action so documents can be e-signed
    'grant_manage_documents_leadership.php', // backfill 'manage_documents' for Secretary/Treasurer; drop it from Member
    'create_document_signatories_table.php', // multi-party signing: per-document signatory slots
    'create_authored_document_templates_table.php', // reusable starting points for the Document Writer
    'add_visibility_to_authored_documents.php', // per-author visibility: shared (default) vs private
    'seed_document_templates.php',  // ready-to-use starter templates (English + Swahili), idempotent
    'add_activity_logs_indexes.php', // indexes for the audit-logs viewer (created_at/user/module/action)
    'create_mkoba_statement_rows_table.php', // M-Koba statement mirror for reconciliation + permission
    'repair_mkoba_scientific_trans_ids.php', // recover Excel-mangled ("3.8E+15") M-Koba trans ids from the receipt
    'add_paid_status_to_expenses.php', // 'paid' state (+ paid_at/paid_by) for death/general/petty-cash expenses
    'backfill_approved_expenses_paid.php', // cash-basis cutover: mark pre-cutover approved expenses as paid (one-time, future-safe)
    'create_leadership_applications_table.php', // leadership applications + positions list + apply/review permissions
    'move_fine_contributions_to_fines.php',     // fines recorded as contributions -> the fines table (income-preserving)
    'create_api_tokens_table.php',              // mobile API Module 1: refresh-token storage (access tokens are stateless JWTs)
    'add_vicoba_reports_permission.php', // register 'vicoba_reports' (the code has always gated on it; the row never existed)
    'grant_mkoba_reconciliation_to_leadership.php', // backfill 'mkoba_reconciliation' grant for Secretary/Treasurer on existing DBs
    'add_petty_cash_permission.php', // register 'petty_cash' (mirrored from 'expenses'); the code has gated on it since it was written, the row never existed
    'add_budget_permission.php', // register 'budget' (leadership-only); the code has gated on it since it was written, the row never existed
    'add_fund_bucket_contribution_types.php', // contributions.contribution_type += share / social_fund / deposit (fund buckets)
    'create_vicoba_loan_tables.php', // VICOBA loans module's own InnoDB tables (types, loans, guarantors, installments, payments)
    'add_member_payouts_permission.php', // register 'member_payouts' (Admin/Chairperson/Secretary — no Treasurer); normalizes record_payout.php's role-name array into RBAC
    'add_late_payment_rules.php', // fines.late_period (+ one-per-month key) and customers.late_rule_dormant, for includes/late_rules.php
    'add_member_entrance_fee.php', // customers.entrance_fee (NULL = the group's fee), for cs_entrance_for()
    'add_sms_platform_columns.php', // sms_logs.charge / provider_message_id / delivery, for BJP's NextSMS account
    'add_sms_reminders.php', // sms_reminder_log (one contribution SMS reminder per member per month), includes/sms_reminders.php
    'add_sms_purchases.php', // sms_purchases (the group's copy of its prepaid SMS bundles, from the registry via bin/sms_sync.php)
    'add_general_expense_categories.php', // Other Expenses categories (AGM, Uniform) + expenses charged to many members (Makato)
    'add_portal_sso.php', // portal_sso_used: one-click portal tickets accepted once (sso.php)
];

echo "== Vikundi database migrations ==\n";
$failed = 0;
foreach ($migrations as $m) {
    $path = __DIR__ . '/' . $m;
    echo "\n-- $m --\n";
    if (!is_file($path)) { echo "  (missing, skipped)\n"; continue; }
    try {
        require $path; // each migration uses the shared $pdo and is idempotent
    } catch (Throwable $e) {
        $failed++;
        echo "  ERROR: " . $e->getMessage() . "\n";
    }
}

echo "\n== Migrations finished" . ($failed ? " with $failed error(s) ==\n" : " successfully ==\n");
exit($failed ? 1 : 0);
