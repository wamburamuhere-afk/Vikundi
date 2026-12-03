<?php
// File: app/dashboard.php
require_once __DIR__ . '/../roots.php';
require_once ROOT_DIR . '/header.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getUrl('login'));
    exit();
}

$user_id = $_SESSION['user_id'];
// Leadership is defined once, in includes/roles.php, because the mobile API has
// to answer the same question without a session. The list that used to live
// here omitted 'chairperson' — the exact name seed_vicoba_roles.php creates —
// so the Chairperson was served the ordinary member dashboard while isAdmin()
// treated them as an admin everywhere else.
require_once ROOT_DIR . '/includes/roles.php';
$is_viongozi = vk_role_is_leadership(
    isset($_SESSION['role_id']) ? (int) $_SESSION['role_id'] : null,
    $user_role_lower
);

// ── ROLES PERMISSIONS FOR DASHBOARD UI ──────────────────────────────────────
$can_manage_members = canView('customers');
$can_view_audit     = canView('audit_logs');
$can_manage_fin     = canView('manage_contributions');
$can_view_library   = canView('library');
$can_view_reports   = canView('vicoba_reports');

// ── Fetch key metrics (NOW PUBLIC FOR ALL ROLES) ──────────────
require_once ROOT_DIR . '/includes/contribution_standing.php';
// One pass over `users` for all three counts — was three separate COUNT(*) scans.
$mrow = $pdo->query("
    SELECT
      COALESCE(SUM(status <> 'deleted' AND user_role <> 'Admin'), 0) AS total,
      COALESCE(SUM(status =  'active'  AND user_role <> 'Admin'), 0) AS active,
      COALESCE(SUM(status =  'pending'), 0)                          AS pending
    FROM users
")->fetch(PDO::FETCH_ASSOC);
$total_members   = (int) $mrow['total'];
$active_members  = (int) $mrow['active'];
$pending_members = (int) $mrow['pending'];
// The "Contributions" KPI shares one definition with the Group Reports savings
// total, via the standing module, so the two can never disagree.
$total_contributions = cs_group_savings_total($pdo);
$month_contributions = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM contributions WHERE status IN ('confirmed', 'approved', '') AND MONTH(contribution_date)=MONTH(NOW()) AND YEAR(contribution_date)=YEAR(NOW())")->fetchColumn();
$pending_contributions_global = (int) $pdo->query("SELECT COUNT(*) FROM contributions c JOIN customers cust ON c.member_id = cust.customer_id WHERE c.status = 'pending' AND cust.status = 'active'")->fetchColumn();

// Specific pending for current user logic
$stmt = $pdo->prepare("SELECT COUNT(*) FROM contributions c JOIN customers cust ON c.member_id = cust.customer_id WHERE cust.user_id = ? AND c.status = 'pending'");
$stmt->execute([$user_id]); 
$my_pending_contributions = (int) $stmt->fetchColumn();
$pending_contributions = $is_viongozi ? $pending_contributions_global : $my_pending_contributions;

$total_pending_fines = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM fines WHERE status = 'pending'")->fetchColumn();

// ── Pending Expenses (General & Death) ───────────────────────────────────
// One pass per table gets BOTH the pending count and the authorised (approved/paid)
// total — each expense table is scanned once instead of twice (the KPI totals below
// read from these rows rather than re-querying).
$de = $pdo->query("SELECT
      COALESCE(SUM(status = 'pending'), 0) AS pending_ct,
      COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN amount ELSE 0 END), 0) AS approved_sum
    FROM death_expenses")->fetch(PDO::FETCH_ASSOC);
$pending_death_expenses = (int) $de['pending_ct'];
// General (other) expenses live in the general_expenses table — the legacy
// `expenses` table is empty/unused, so this chip never appeared before.
$ge = $pdo->query("SELECT
      COALESCE(SUM(status = 'pending'), 0) AS pending_ct,
      COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN amount ELSE 0 END), 0) AS approved_sum
    FROM general_expenses")->fetch(PDO::FETCH_ASSOC);
$pending_general_expenses = (int) $ge['pending_ct'];
$pending_budgets = (int) $pdo->query("SELECT COUNT(*) FROM budgets WHERE status = 'pending'")->fetchColumn();

// ── Death Expenses & Net Balance (audit H1: single source of truth) ───────
require_once ROOT_DIR . '/includes/finance.php';
// "Expenses" KPI = total authorised expenses (approved OR paid) — stable across the
// paid transition. Read from the single-pass rows fetched above (no re-query). The
// balance is the only view that goes strict cash basis.
$total_death_expenses   = (float) $de['approved_sum'];
$total_general_expenses = (float) $ge['approved_sum'];
$total_all_expenses = $total_death_expenses + $total_general_expenses;
$net_balance = getGroupFundBalance($pdo); // cash basis: money in − money actually paid out
$approved_not_paid = approvedNotYetPaidExpenses($pdo); // authorised but not yet disbursed

// ── My own stats if Member ───────────────────────────────────────────────
$my_total_contributions = 0; $my_pending_contributions = 0;
if (!$is_viongozi) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(c.amount),0) FROM contributions c JOIN customers cu ON c.member_id=cu.customer_id WHERE cu.user_id=? AND c.status IN ('confirmed', 'approved', '')");
    $stmt->execute([$user_id]); $my_total_contributions = (float) $stmt->fetchColumn();
}

// ── Am I behind on contributions? ────────────────────────────────────────
// Read from the same module the statement prints, never recomputed here. A
// dashboard saying "you owe 60,000" above a statement showing a different figure
// is how a member stops trusting both, so there is exactly one calculation.
require_once ROOT_DIR . '/includes/contribution_standing.php';
$my_arrears = ['behind' => false, 'amount' => 0.0, 'months' => 0, 'oldest' => null];
$my_member_id = 0;
$own = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id = ?");
$own->execute([$user_id]);
$my_member_id = (int) ($own->fetchColumn() ?: 0);
if ($my_member_id) {
    $my_arrears = cs_member_arrears($pdo, $my_member_id);
}

// ── Monthly contributions trend (last 6 months) ───────────────────────────
// Two grouped queries fill six pre-seeded month buckets. This was a 6-iteration
// loop firing 2 queries each (12 round-trips) for the identical result; letting
// MySQL GROUP BY month does it in one scan per dataset.
$months_labels = []; $months_data = []; $months_expenses = [];
$keys = []; $bucket_c = []; $bucket_e = [];          // 'Y-m' => total, in display order
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("-$i months");
    $key = date('Y-m', $ts);
    $keys[] = $key;
    $months_labels[] = date('M Y', $ts);
    $bucket_c[$key] = 0.0;
    $bucket_e[$key] = 0.0;
}
$since = $keys[0] . '-01';                            // first day of the earliest bucket

// Contributions per month (one scan).
$stmt = $pdo->prepare("SELECT DATE_FORMAT(contribution_date, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total
                       FROM contributions
                       WHERE status IN ('confirmed', 'approved', '') AND contribution_date >= ?
                       GROUP BY ym");
$stmt->execute([$since]);
foreach ($stmt as $r) { if (isset($bucket_c[$r['ym']])) $bucket_c[$r['ym']] = (float) $r['total']; }

// Expenses per month = approved/paid death + general (matches the Expenses KPI), one scan.
$stmt = $pdo->prepare("SELECT ym, COALESCE(SUM(amount),0) AS total FROM (
        SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, amount FROM death_expenses   WHERE status IN ('approved','paid') AND expense_date >= ?
        UNION ALL
        SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, amount FROM general_expenses WHERE status IN ('approved','paid') AND expense_date >= ?
    ) x GROUP BY ym");
$stmt->execute([$since, $since]);
foreach ($stmt as $r) { if (isset($bucket_e[$r['ym']])) $bucket_e[$r['ym']] = (float) $r['total']; }

foreach ($keys as $k) { $months_data[] = $bucket_c[$k]; $months_expenses[] = $bucket_e[$k]; }

// ── AUDIT LOGS - REAL DATA & TIME ──────────────────────────────────────────
$activity_logs = [];
if (in_array($user_role_lower, ['admin', 'chairman', 'mwenyekiti'])) {
    try {
        $stmt = $pdo->query("
            SELECT al.*, 
                CONCAT(u.first_name, ' ', u.last_name) as full_name,
                u.user_role as role,
                TIMESTAMPDIFF(SECOND, al.created_at, NOW()) as secs_ago,
                TIMESTAMPDIFF(MINUTE, al.created_at, NOW()) as mins_ago,
                TIMESTAMPDIFF(HOUR, al.created_at, NOW()) as hrs_ago
            FROM activity_logs al 
            JOIN users u ON al.user_id = u.user_id 
            ORDER BY al.created_at DESC 
            LIMIT 10
        ");
        $activity_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { $activity_logs = []; }
}

$lang = $_SESSION['preferred_language'] ?? 'en';
$is_sw = ($lang === 'sw');

// audit M1: delegate to the central formatter so the symbol matches the rest of
// the app (TSh); 0 decimals keeps dashboard cards on whole shillings.
function fmt_currency($n) { return format_currency($n, 'TZS', 0); }

function fmt_time_ago($log) {
    if ($log['hrs_ago'] > 23) return date('d/m/Y', strtotime($log['created_at']));
    if ($log['hrs_ago'] > 0)  return t('dashboard.hours_ago',   ['n' => $log['hrs_ago']]);
    if ($log['mins_ago'] > 0) return t('dashboard.minutes_ago', ['n' => $log['mins_ago']]);
    return t('dashboard.just_now');
}

$sw_months = [1=>'Januari', 2=>'Februari', 3=>'Machi', 4=>'Aprili', 5=>'Mei', 6=>'Juni', 7=>'Julai', 8=>'Agosti', 9=>'Septemba', 10=>'Oktoba', 11=>'Novemba', 12=>'Desemba'];
$en_months = [1=>'January', 2=>'February', 3=>'March', 4=>'April', 5=>'May', 6=>'June', 7=>'July', 8=>'August', 9=>'September', 10=>'October', 11=>'November', 12=>'December'];
$display_month = $is_sw ? $sw_months[date('n')] : $en_months[date('n')];
?>

<div class="vk-dashboard">

    <!-- ── CONTRIBUTION ARREARS ───────────────────────────────────────────
         Shown only to a member who is actually behind. Never shown to someone
         who is up to date or ahead: a standing "you owe nothing" banner trains
         people to stop reading the banner. -->
    <?php if ($my_arrears['behind']): ?>
    <div class="vk-arrears-note shadow-sm mb-3">
        <div class="d-flex flex-wrap align-items-center gap-3 px-3 px-md-4 py-3">
            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
            <div class="flex-grow-1">
                <div class="fw-bold" style="font-size:1.05rem;">
                    <?php if ($is_sw): ?>
                        Unadaiwa <strong>TSh <?= number_format($my_arrears['amount'], 0) ?></strong>
                        kwa <?= $my_arrears['months'] ?> <?= $my_arrears['months'] === 1 ? 'mwezi' : 'miezi' ?>
                    <?php else: ?>
                        You owe <strong>TSh <?= number_format($my_arrears['amount'], 0) ?></strong>
                        for <?= $my_arrears['months'] ?> <?= $my_arrears['months'] === 1 ? 'month' : 'months' ?>
                    <?php endif; ?>
                </div>
                <div class="small opacity-75">
                    <?= $is_sw
                        ? 'Michango ambayo haijakamilika. Angalia taarifa yako kuona miezi husika.'
                        : 'Contributions not yet complete. Open your statement to see which months.' ?>
                </div>
            </div>
            <a href="<?= getUrl('member_statement') ?>" class="btn btn-light btn-sm rounded-pill px-3 fw-bold">
                <i class="bi bi-file-earmark-text me-1"></i>
                <?= $is_sw ? 'Taarifa Yangu' : 'My Statement' ?>
            </a>
        </div>
    </div>
    <style>
    .vk-arrears-note {
        background:linear-gradient(135deg,#b02a37,#8b1f2a); color:#fff; border-radius:12px;
    }
    .vk-arrears-note .btn-light { color:#b02a37; }
    </style>
    <?php endif; ?>

    <!-- ── ALERT BANNER ─────────────────── -->
    <?php 
    if ($is_viongozi) {
        $total_pending = ($can_manage_members ? $pending_members : 0) + $pending_contributions + $pending_death_expenses + $pending_general_expenses + $pending_budgets;
    } else {
        $total_pending = $pending_contributions;
    }
    if ($total_pending > 0): 
    ?>
    <div class="vk-alert-strip shadow-sm">
        <div class="px-3 px-md-4 py-2 d-flex flex-wrap align-items-center gap-3">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-octagon-fill text-warning fs-5"></i>
                <strong class="text-white"><?= et('dashboard.action_required') ?></strong>
                <span class="badge bg-danger rounded-pill px-3"><?= $total_pending ?></span>
            </div>

            <button id="btnToggleAlerts" class="btn btn-sm btn-outline-light py-0 px-2" type="button" data-bs-toggle="collapse" data-bs-target="#alertDetails" style="font-size: 0.75rem;">
                <i class="bi bi-eye me-1"></i> <?= et('dashboard.view_details') ?>
            </button>

            <div class="collapse flex-grow-1" id="alertDetails">
                <div class="d-flex flex-wrap gap-2 py-1">
                    <?php if ($can_manage_members && $pending_members > 0): ?>
                    <a href="<?= getUrl('member_approvals') ?>" class="vk-alert-chip">
                        <i class="bi bi-person-check"></i> <?= $pending_members ?> <?= et('dashboard.new_members') ?>
                    </a>
                    <?php endif; ?>
                    
                    <?php if ($pending_contributions > 0): ?>
                    <a href="<?= getUrl('manage_contributions') ?>" class="vk-alert-chip vk-chip-yellow">
                        <i class="bi bi-cash-coin"></i> <?= $pending_contributions ?> <?= et('dashboard.pending_contributions') ?>
                    </a>
                    <?php endif; ?>

                    <?php if ($is_viongozi && $pending_death_expenses > 0): ?>
                    <a href="<?= getUrl('expenses') ?>?status=pending" class="vk-alert-chip vk-chip-red">
                        <i class="bi bi-heart-pulse"></i> <?= $pending_death_expenses ?> <?= et('dashboard.condolences') ?>
                    </a>
                    <?php endif; ?>

                    <?php if ($is_viongozi && $pending_general_expenses > 0): ?>
                    <a href="<?= getUrl('other_expenses') ?>?status=pending" class="vk-alert-chip vk-chip-orange">
                        <i class="bi bi-cart-dash"></i> <?= $pending_general_expenses ?> <?= et('dashboard.general_expenses') ?>
                    </a>
                    <?php endif; ?>

                    <?php if ($is_viongozi && $pending_budgets > 0): ?>
                    <a href="<?= getUrl('budget') ?>?status=pending" class="vk-alert-chip vk-chip-teal">
                        <i class="bi bi-pie-chart"></i> <?= $pending_budgets ?> <?= et('dashboard.pending_budgets') ?>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const ad = document.getElementById('alertDetails');
        const bt = document.getElementById('btnToggleAlerts');
        if (ad && bt) {
            ad.addEventListener('show.bs.collapse', () => bt.innerHTML = '<i class="bi bi-eye-slash me-1"></i> <?= et('dashboard.hide') ?>');
            ad.addEventListener('hide.bs.collapse', () => bt.innerHTML = '<i class="bi bi-eye me-1"></i> <?= et('dashboard.view_details') ?>');
        }
    });
    </script>
    <?php endif; ?>

    <div class="pt-4 pb-5 px-3 px-md-4">
        <!-- ── QUICK ACTIONS ────────────────────── -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom"><h6 class="mb-0 fw-bold text-dark uppercase small"><i class="bi bi-lightning-charge-fill text-warning me-2"></i><?= et('dashboard.quick_actions') ?></h6></div>
            <div class="card-body">
                <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
                    <?php if ($can_manage_members): ?>
                    <div class="col"><a href="<?= getUrl('member_approvals') ?>" class="vk-quick-btn vk-qb-blue"><i class="bi bi-person-plus"></i><span><?= et('dashboard.register_approve') ?></span></a></div>
                    <?php endif; ?>

                    <div class="col"><a href="<?= getUrl('manage_contributions') ?>" class="vk-quick-btn vk-qb-green"><i class="bi bi-piggy-bank"></i><span><?= et('dashboard.contributions') ?></span></a></div>

                    <?php if ($can_manage_fin): ?>
                    <div class="col"><a href="<?= getUrl('death_expenses') ?>" class="vk-quick-btn vk-qb-red"><i class="bi bi-heart-pulse"></i><span><?= et('dashboard.condolences') ?></span></a></div>
                    <?php endif; ?>

                    <?php if ($is_viongozi): ?>
                    <div class="col"><a href="<?= getUrl('customers') ?>" class="vk-quick-btn vk-qb-purple"><i class="bi bi-people"></i><span><?= et('dashboard.members_list') ?></span></a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ── KPI CARDS (NOW 5 IN ONE ROW) ────────────────────────── -->
        <?php
        $curr_y = date('Y'); $curr_m = date('n');
        $b_stmt = $pdo->prepare("SELECT SUM(allocated_amount) as t_alloc FROM budgets WHERE budget_year = ? AND budget_month = ?");
        $b_stmt->execute([$curr_y, $curr_m]);
        $dash_alloc = (float)($b_stmt->fetchColumn() ?? 0);
        ?>
        <div class="row g-2 g-md-3 mb-4 row-cols-2 row-cols-md-3 row-cols-lg-5">
            <!-- 1. Members -->
            <div class="col">
                <div class="vk-kpi-card vk-kpi-blue h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="vk-kpi-label"><?= et('dashboard.members') ?></div>
                        <div class="vk-kpi-val mt-1"><?= $total_members ?></div>
                    </div>
                    <div class="vk-kpi-sub mt-2"><?= $active_members ?> <?= et('dashboard.active') ?></div>
                </div>
            </div>
            <!-- 2. Balance -->
            <div class="col">
                <div class="vk-kpi-card vk-kpi-green h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="vk-kpi-label"><?= et('dashboard.balance') ?></div>
                        <div class="vk-kpi-val mt-1" style="font-size: 1.1rem;"><?= fmt_currency($net_balance) ?></div>
                    </div>
                    <?php if ($is_viongozi && ($approved_not_paid > 0 || $total_pending_fines > 0)): ?>
                    <div class="vk-kpi-sub mt-2">
                        <?php if ($approved_not_paid > 0): ?>
                        <div title="<?= et('dashboard.approved_not_paid') ?>">
                            <i class="bi bi-hourglass-split"></i> <?= fmt_currency($approved_not_paid) ?> <?= et('dashboard.approved_not_paid') ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($total_pending_fines > 0): ?>
                        <div title="<?= et('dashboard.fines_owed') ?>">
                            <i class="bi bi-arrow-down-left-circle"></i> <?= fmt_currency($total_pending_fines) ?> <?= et('dashboard.fines_owed') ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <div class="vk-kpi-sub mt-2"><?= et('dashboard.as_of_today') ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <!-- 3. Expenses -->
            <div class="col">
                <div class="vk-kpi-card vk-kpi-orange h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="vk-kpi-label"><?= et('dashboard.expenses') ?></div>
                        <div class="vk-kpi-val mt-1" style="font-size: 1.1rem;"><?= fmt_currency($total_all_expenses) ?></div>
                    </div>
                    <div class="vk-kpi-sub mt-2"><?= et('dashboard.total') ?></div>
                </div>
            </div>
            <!-- 4. Contributions -->
            <div class="col">
                <div class="vk-kpi-card vk-kpi-purple h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="vk-kpi-label"><?= et('dashboard.contributions') ?></div>
                        <div class="vk-kpi-val mt-1" style="font-size: 1.1rem;"><?= fmt_currency($total_contributions) ?></div>
                    </div>
                    <div class="vk-kpi-sub mt-2"><?= et('dashboard.verified') ?></div>
                </div>
            </div>
            <!-- 5. Budget Allocated (NEW - Teal Color) -->
            <div class="col">
                <div class="vk-kpi-card vk-kpi-teal h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="vk-kpi-label"><?= et('dashboard.budget_allocated') ?></div>
                        <div class="vk-kpi-val mt-1" style="font-size: 1.1rem;"><?= fmt_currency($dash_alloc) ?></div>
                    </div>
                    <div class="vk-kpi-sub mt-2"><?= $display_month ?></div>
                </div>
            </div>
        </div>

        <?php
        // Prepaid SMS (shared server only): leaders see what is left, and a warning when low.
        $dash_sms = null;
        if ($is_viongozi) {
            require_once ROOT_DIR . '/includes/sms_platform.php';
            if (($dash_plat = vk_sms_platform()) !== null && $dash_plat['sender_id'] !== '') {
                $dash_sms = vk_sms_balance($pdo, $dash_plat);
            }
        }
        if ($dash_sms !== null):
            $dash_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
            $dash_low = vk_sms_low($dash_sms['left'], $dash_sms['bought']); ?>
        <a href="<?= getUrl('sms_settings') ?>" class="d-flex align-items-center gap-2 mb-4 px-3 py-2 rounded-3 text-decoration-none border <?= $dash_sms['left'] === 0 ? 'border-danger bg-danger-subtle text-danger' : ($dash_low ? 'border-warning bg-warning-subtle text-dark' : 'bg-white text-dark') ?>">
            <i class="bi bi-phone-vibrate"></i>
            <span><strong><?= number_format($dash_sms['left']) ?></strong> <?= $dash_sw ? 'SMS zimebaki' : 'SMS left' ?>
                <span class="text-muted small">(<?= $dash_sw ? 'kati ya' : 'of' ?> <?= number_format($dash_sms['bought']) ?>)</span></span>
            <?php if ($dash_low): ?><span class="small fw-semibold ms-1"><?= $dash_sms['left'] === 0
                ? ($dash_sw ? 'Zimeisha: nunueni zaidi kutoka BJP Technologies.' : 'None left: buy more from BJP Technologies.')
                : ($dash_sw ? 'Zinakaribia kuisha: nunueni zaidi.' : 'Running low: buy more.') ?></span><?php endif; ?>
            <i class="bi bi-chevron-right ms-auto"></i>
        </a>
        <?php endif; ?>

        <!-- ── MAIN CONTENT (Audit Logs Replaces Pending List) ────────────────── -->
        <div class="row g-4">
            <?php 
            $show_logs = in_array($user_role_lower, ['admin', 'chairman', 'mwenyekiti']); 
            $chart_col = $show_logs ? 'col-lg-7' : 'col-lg-12';
            ?>
            <!-- Chart Left -->
            <div class="<?= $chart_col ?>">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold"><i class="bi bi-graph-up-arrow text-primary me-2"></i><?= et('dashboard.contribution_trend') ?></h6>
                        <small class="text-muted"><?= date('Y') ?></small>
                    </div>
                    <div class="card-body"><canvas id="contributionsChart" height="200"></canvas></div>
                </div>
            </div>

            <!-- Audit Logs Right (NEW PLACEMENT) - Limited to Admin & Chairman -->
            <?php if (in_array($user_role_lower, ['admin', 'chairman', 'mwenyekiti'])): ?>
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                        <h6 class="mb-0 fw-bold"><i class="bi bi-journal-text text-danger me-2"></i><?= et('dashboard.audit_logs') ?></h6>
                        <a href="<?= getUrl('audit-logs') ?>" class="btn btn-sm btn-outline-danger px-3 rounded-pill fw-bold"><?= et('dashboard.view_all') ?></a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" style="font-size: .85rem;">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="ps-3 border-0"><?= et('dashboard.user') ?></th>
                                        <th class="border-0"><?= et('dashboard.description') ?></th>
                                        <th class="pe-3 text-end border-0"><?= et('dashboard.time') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($activity_logs)): ?>
                                    <tr><td colspan="3" class="text-center py-5 text-muted small"><?= et('dashboard.no_activity') ?></td></tr>
                                    <?php else: ?>
                                    <?php foreach ($activity_logs as $log): ?>
                                    <tr>
                                        <td class="ps-3 py-3">
                                            <div class="fw-bold"><?= htmlspecialchars($log['full_name'] ?? t('dashboard.system')) ?></div>
                                            <span class="badge bg-light text-dark border-0 small px-0 text-uppercase" style="font-size: 10px;"><?= $log['role'] ?? '-' ?></span>
                                        </td>
                                        <td>
                                            <?php 
                                            // The user requested to show the full description rather than just the action type here
                                            $desc = $log['description'];
                                            $module = $log['module'];
                                            $lang = $_SESSION['preferred_language'] ?? 'en';
                                            
                                            $clean_module = $module;
                                            if ($lang === 'en') {
                                                $translations = [
                                                    'Mifumo' => 'System',
                                                    'Mwanachama' => 'Member',
                                                    'Mkopo' => 'Loan',
                                                    'Mchango' => 'Contribution',
                                                    'Faini' => 'Fine'
                                                ];
                                                $clean_module = str_replace(array_keys($translations), array_values($translations), $module);
                                            }
                                            ?>
                                            <div class="text-truncate text-dark" style="max-width: 250px;" title="<?= htmlspecialchars($desc) ?>">
                                                <?= htmlspecialchars($desc) ?>
                                            </div>
                                            <?php if (strtolower($module) !== 'navigation'): ?>
                                            <small class="text-muted text-uppercase fw-bold" style="font-size: 9px;"><?= htmlspecialchars($clean_module) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pe-3 text-end text-muted small fw-bold"><?= fmt_time_ago($log) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const ctx = document.getElementById('contributionsChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: <?= json_encode($months_labels) ?>,
        // Money in vs money out per month: contributions (blue) and expenses (amber).
        datasets: [
            { label: 'Contributions', data: <?= json_encode($months_data) ?>, backgroundColor: '#1769aa', hoverBackgroundColor: '#0f4c81', borderWidth: 0, borderRadius: 6, maxBarThickness: 26 },
            { label: 'Expenses', data: <?= json_encode($months_expenses) ?>, backgroundColor: '#d97706', hoverBackgroundColor: '#b45309', borderWidth: 0, borderRadius: 6, maxBarThickness: 26 }
        ]
    },
    options: { responsive: true,
        plugins: {
            legend: { display: true, position: 'top', labels: { boxWidth: 12, usePointStyle: true, pointStyle: 'rectRounded' } },
            tooltip: { callbacks: { label: c => c.dataset.label + ': TSh ' + Number(c.raw).toLocaleString() } }
        },
        scales: {
            y: { beginAtZero: true, grid: { color: '#eef2f6' }, border: { display: false }, ticks: { callback: v => 'TSh ' + v.toLocaleString() } },
            x: { grid: { display: false }, border: { display: false } }
        }
    }
});
</script>

<style>
.vk-dashboard { background: #f8fafc; min-height: 100vh; }
.vk-alert-strip { background: #1e293b; border-bottom: 3px solid #f59e0b; }
.vk-alert-chip { background: rgba(245,158,11,0.1); border: 1px solid rgba(245,158,11,0.3); color: #fbbf24; border-radius: 20px; padding: 2px 12px; font-size: .8rem; text-decoration: none; }
/* Clean white cards with a coloured left border — matching the member home. */
.vk-kpi-card { background: #fff; border: 1px solid #e4e9ef; border-left: 5px solid #1769aa; border-radius: 12px; padding: 18px 20px; color: #1b2733; overflow: hidden; position: relative; transition: .3s; }
.vk-kpi-card:hover { transform: translateY(-3px); box-shadow: 0 8px 18px rgba(20,40,60,0.09); }
.vk-kpi-val { font-size: 1.7rem; font-weight: 800; line-height: 1.1; color: #1769aa; }
.vk-kpi-label { font-size: .72rem; color: #5b6b7a; opacity: 1; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
.vk-kpi-sub { font-size: .72rem; color: #8794a3; font-weight: 600; }
.vk-kpi-blue   { border-left-color: #1769aa; } .vk-kpi-blue   .vk-kpi-val { color: #1769aa; }
.vk-kpi-green  { border-left-color: #1a7f4b; } .vk-kpi-green  .vk-kpi-val { color: #1a7f4b; }
.vk-kpi-orange { border-left-color: #d97706; } .vk-kpi-orange .vk-kpi-val { color: #d97706; }
.vk-kpi-purple { border-left-color: #7c3aed; } .vk-kpi-purple .vk-kpi-val { color: #7c3aed; }
.vk-kpi-teal   { border-left-color: #0891b2; } .vk-kpi-teal   .vk-kpi-val { color: #0891b2; }
.vk-quick-btn { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 18px; border-radius: 12px; text-decoration: none; font-size: .85rem; font-weight: 600; background: #fff; border: 1px solid #e2e8f0; color: #475569; transition: all .3s; }
.vk-quick-btn:hover { background: #3b82f6 !important; color: #fff !important; transform: translateY(-3px); }
@media (max-width: 768px) {
    .vk-kpi-val { font-size: 1.1rem !important; }
    .vk-kpi-label { font-size: 0.7rem !important; }
    .vk-kpi-sub { font-size: 0.65rem !important; }
    .vk-kpi-card { padding: 15px !important; }
    .vk-quick-btn { padding: 12px !important; font-size: 0.75rem !important; min-height: 100px; text-align: center; }
    .vk-quick-btn i { font-size: 1.25rem !important; }
}
.vk-quick-btn i { font-size: 1.5rem; }
.vk-qb-blue { color: #2563eb; }
.vk-qb-green { color: #10b981; }
.vk-qb-purple { color: #8b5cf6; }
.vk-qb-teal { color: #14b8a6; }
.vk-qb-red { color: #ef4444; }
.vk-chip-yellow { color: #fbbf24 !important; background: rgba(245,158,11,0.1) !important; }
.vk-chip-red { color: #ef4444 !important; background: rgba(239,68,68,0.1) !important; border-color: rgba(239,68,68,0.3) !important; }
.vk-chip-orange { color: #f97316 !important; background: rgba(249,115,22,0.1) !important; border-color: rgba(249,115,22,0.3) !important; }
.vk-chip-teal { color: #14b8a6 !important; background: rgba(20,184,166,0.1) !important; border-color: rgba(20,184,166,0.3) !important; }
</style>

<?php require_once ROOT_DIR . '/footer.php'; ?>