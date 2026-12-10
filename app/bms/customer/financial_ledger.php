<?php
// app/bms/customer/financial_ledger.php
require_once __DIR__ . '/../../../roots.php';
require_once ROOT_DIR . '/header.php';

// Check permission properly using the new RBAC system
if (!canView('vicoba_reports')) {
    $lang = $_SESSION['preferred_language'] ?? 'en';
    $title = ($lang === 'sw') ? 'Ufikiaji Umekataliwa' : 'Access Denied';
    $msg = ($lang === 'sw') ? 'Samahani, huna ruhusa ya kuona ripoti hii.' : 'Sorry, you do not have permission to view this report.';
    $btn = ($lang === 'sw') ? 'Rudi Dashboard' : 'Back to Dashboard';
    $url = getUrl('dashboard');

    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'error',
            title: '$title',
            text: '$msg',
            confirmButtonColor: '#0d6efd',
            confirmButtonText: '$btn',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = '$url';
            }
        });
    });
    </script>
    <div class='container py-5 text-center' style='min-height: 70vh; display: flex; align-items: center; justify-content: center;'>
        <div>
            <div class='display-1 text-danger opacity-25 mb-4'><i class='bi bi-shield-lock'></i></div>
            <h3 class='text-muted'>$title</h3>
            <p class='text-muted'>$msg</p>
            <a href='$url' class='btn btn-primary mt-3'>$btn</a>
        </div>
    </div>";
    require_once ROOT_DIR . '/footer.php';
    exit();
}

$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';

// Shared contribution-standing rules (opening detection, total/deficit/status) —
// the one place every screen agrees on the math. See includes/contribution_standing.php.
require_once ROOT_DIR . '/includes/contribution_standing.php';

// 1. Fetch Group Settings (Rates & Branding)
$stmt = $pdo->query("SELECT setting_key, setting_value FROM group_settings");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
// No fixed monthly => no target (save-what-you-can), matching the module. The old
// `?? 10000` fabricated a target — and false deficits — whenever this was unset.
$monthly_rate = (float)($settings['monthly_contribution'] ?? 0);
$entrance_fee_rate = (float)($settings['entrance_fee'] ?? 0); // the group fee; a member may have their own (cs_entrance_for)
// The group's 'mkoba_pays_entrance' switch: M-Koba money pays the entrance fee first,
// then the months, instead of standing aside as an opening balance. Off by default.
$mkoba_pays_entrance = cs_mkoba_pays_entrance($settings);
$agm_fee_rate = (float)($settings['agm_fee'] ?? 0);
$group_logo = $settings['group_logo'] ?? 'logo1.png';
$group_name = $settings['group_name'] ?? 'VIKUNDI SYSTEM';
$contribution_start_date = $settings['contribution_start_date'] ?? null;

// 2. Filter logic (Date Range)
$start_date = $_GET['start_date'] ?? date('Y-01-01');
$end_date = $_GET['end_date'] ?? date('Y-12-31');

// Calculate months in range for Target
$ts1 = strtotime($start_date);
$ts2 = strtotime($end_date);
$year1 = date('Y', $ts1);
$year2 = date('Y', $ts2);
$month1 = date('m', $ts1);
$month2 = date('m', $ts2);
$diff_months = (($year2 - $year1) * 12) + ($month2 - $month1) + 1;

// Each column's own monthly target: the flat amount, or the rate in force that
// month when the group keeps a rate history (UKUU: 5,000, then 10,000).
$monthly_rule = cr_monthly_rule($settings);
$col_rates = [];
for ($i = 0; $i < $diff_months; $i++) {
    $cts = strtotime("+$i months", $ts1);
    $col_rates[$i] = cr_rate_for($monthly_rule, (int) date('Y', $cts), (int) date('n', $cts));
}

// 3. Fetch All Members. The "M-Koba Name" is stored on the customer (mpesa_name)
// but the one-off import never populated it — so fall back to the name captured on
// that member's imported contribution rows, which fills the column instead of "—".
$stmt = $pdo->query("
    SELECT c.customer_id, c.first_name, c.last_name,
           COALESCE(NULLIF(c.mpesa_name, ''),
                    (SELECT mkoba_member_name FROM contributions
                      WHERE member_id = c.customer_id AND mkoba_member_name IS NOT NULL AND mkoba_member_name <> ''
                      LIMIT 1)) AS mpesa_name,
           c.status, c.created_at, c.entrance_fee
    FROM customers c
    WHERE c.status != 'deleted'
    ORDER BY c.first_name ASC");
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Fetch All Confirmed Contributions in Range
// NOTE: this system approves contributions to status 'approved' (the Pending
// Approvals workflow), so filtering only on 'confirmed' matched nothing and the
// whole ledger read as zero. Accept the same status set the rest of the system
// treats as valid (see the funeral-aid report and death analysis).
$stmt = $pdo->prepare("
    SELECT member_id, amount, contribution_type, contribution_date, mkoba_trans_id, account
    FROM contributions
    WHERE status IN ('confirmed', 'approved', '')
    AND contribution_date BETWEEN ? AND ?
");
$stmt->execute([$start_date, $end_date]);
$contributions = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);

// 5. Fetch Member Payouts (Assistance)
$stmt = $pdo->prepare("
    SELECT member_id, SUM(amount) as total_assistance 
    FROM member_payouts 
    WHERE status = 'paid' 
    AND payout_date BETWEEN ? AND ?
    GROUP BY member_id
");
$stmt->execute([$start_date, $end_date]);
$payouts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// 6. Makato: approved expenses charged to members (AGM, Uniform…), in the same range.
require_once __DIR__ . '/../../../includes/expense_categories.php';
$makato = vk_member_deductions($pdo, $start_date, $end_date);

function fmt($n) { return number_format($n, 0); }
?>


    <!-- Standard Print Header (Visible ONLY on Print) -->
    <div class="d-none d-print-block">
        <div class="text-center mb-4">
            <img src="/assets/images/<?= htmlspecialchars($group_logo ?? 'logo1.png') ?>" alt="Logo" style="height: 80px; width: auto; margin-bottom: 10px; object-fit: contain;">
            <h2 class="fw-bold mb-1 text-uppercase" style="color: #0d6efd !important;"><?= htmlspecialchars($group_name ?? 'KIKUNDI') ?></h2>
            <h4 class="fw-bold text-dark text-uppercase border-top border-bottom py-2 mt-2">
                <?= $is_sw ? 'LEDGER YA FEDHA YA KIKUNDI' : 'GROUP FINANCIAL LEDGER' ?>
            </h4>
            <div class="small text-muted mt-1"><?= $is_sw ? 'Tarehe ya Printi:' : 'Print Date:' ?> <?= date('d m, Y H:i') ?></div>
        </div>
    </div>

    <div class="row mb-3 align-items-center">

        <div class="col-12">
            <h2 class="fw-bold text-dark mb-1"><i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i> <?= $is_sw ? 'Ledger ya Fedha ya Kikundi' : 'Group Financial Ledger' ?></h2>
            <p class="text-muted mb-3 small"><?= $is_sw ? 'Ripoti ya michango, makato, na ziada ya kila mwanachama.' : 'Report of contributions, deductions, and balance for each member.' ?></p>
            
            <div class="bg-white p-3 rounded-3 shadow-sm d-print-none mb-3 border">
                <div class="row g-3 align-items-center">
                    <!-- Unified Toolbar: Action Buttons & Show Entries on the Right -->
                    <div class="col-12 d-flex flex-wrap gap-3 align-items-center justify-content-between">
                        
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <button type="button" onclick="window.print()" class="btn btn-sm btn-light border shadow-sm px-3 text-primary fw-bold bg-white">
                                <i class="bi bi-printer me-1"></i> <?= $is_sw ? 'Print' : 'Print' ?>
                            </button>
                            <div class="btn-group shadow-sm">
                                <button type="button" class="btn btn-sm btn-light border px-3 text-success fw-bold bg-white dropdown-toggle" data-bs-toggle="dropdown">
                                    <i class="bi bi-download me-1"></i> Export
                                </button>
                                <ul class="dropdown-menu border-0 shadow">
                                    <li><a class="dropdown-item py-2" href="#" onclick="exportLedger('excel')"><i class="bi bi-file-earmark-excel text-success me-2"></i> Excel Spreadsheet</a></li>
                                    <li><a class="dropdown-item py-2" href="#" onclick="exportLedger('pdf')"><i class="bi bi-file-earmark-pdf text-danger me-2"></i> PDF Document</a></li>
                                </ul>
                            </div>
                            <div class="vr mx-1 d-none d-md-block" style="height: 25px;"></div>
                            <div id="customLengthMenu" class="small"></div>
                        </div>

                        <form class="d-flex mt-2 mt-md-0">
                            <div class="input-group input-group-sm border rounded shadow-sm bg-white overflow-hidden">
                                <span class="input-group-text bg-white border-0 text-muted small"><?= $is_sw ? 'Kuanzia' : 'From' ?></span>
                                <input type="date" name="start_date" class="form-control border-0" value="<?= $start_date ?>" style="width: 125px;">
                                <span class="input-group-text bg-white border-0 text-muted small"><?= $is_sw ? 'Mpaka' : 'To' ?></span>
                                <input type="date" name="end_date" class="form-control border-0" value="<?= $end_date ?>" style="width: 125px;">
                                <button type="submit" class="btn btn-primary border-0 px-3">
                                    <i class="bi bi-filter"></i>
                                </button>
                            </div>
                        </form>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 border-top border-primary border-4 overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive w-100" style="overflow-x: auto;">
                <table id="ledgerTable" class="table table-hover align-middle mb-0 w-100" style="font-size: 0.85rem;">
                    <thead class="bg-white align-middle border-bottom">
                        <tr>
                            <th rowspan="2" class="bg-light border-0 text-center" style="width: 45px;">S/N</th>
                            <th rowspan="2" class="text-primary text-center"><?= $is_sw ? 'Jina la Mwanachama' : 'Member Name' ?></th>
                            <th rowspan="2" class="text-center"><?= $is_sw ? 'Jina la M-Koba' : 'M-Koba Name' ?></th>
                            <th rowspan="2" class="text-center text-success"><?= $is_sw ? 'Akiba ya M-Koba' : 'Opening (M-Koba)' ?></th>
                            <th rowspan="2" class="text-center"><?= $is_sw ? 'Kiingilio' : 'Entrance' ?></th>
                            <th colspan="<?= $diff_months ?>" class="text-primary border-bottom text-center"><?= $is_sw ? 'Michango ya Kila Mwezi (Monthly)' : 'Monthly Subscriptions' ?></th>
                            <th rowspan="2" class="bg-light fw-bold text-center"><?= $is_sw ? 'Jumla' : 'Total' ?></th>
                            <th rowspan="2" class="text-center"><?= $is_sw ? 'Misaada' : 'Aid' ?></th>
                            <th rowspan="2" class="text-center" title="<?= $is_sw ? 'AGM, Uniform na matumizi mengine yanayokatwa kwa mwanachama' : 'AGM, Uniform and other expenses charged to the member' ?>"><?= $is_sw ? 'Makato' : 'Deductions' ?></th>
                            <th rowspan="2" class="fw-bold text-center text-primary"><?= $is_sw ? 'Baki' : 'Balance' ?></th>
                            <th colspan="2" class="bg-light text-center"><?= $is_sw ? 'Target' : 'Target' ?></th>
                            <th rowspan="2" class="fw-bold text-center text-primary"><?= $is_sw ? 'Ziada / Pungufu' : 'Surplus / Deficit' ?></th>
                        </tr>
                        <tr>
                            <?php 
                            for($i=0; $i<$diff_months; $i++) {
                                echo "<th class='fw-normal text-center'>" . date($is_sw ? 'M y' : 'M y', strtotime("+$i months", $ts1)) . "</th>";
                            }
                            ?>
                            <th class="bg-light fw-normal text-center"><?= $is_sw ? 'Miezi' : 'M' ?></th>
                            <th class="bg-light fw-normal text-center"><?= $is_sw ? 'Target' : 'T' ?></th>
                        </tr>
                    </thead>
                    <tbody class="bg-white">
                        <?php
                        $grand_total_contributed = 0;
                        $grand_total_target = 0;
                        $ledger_rows = [];
                        foreach ($members as $idx => $m):
                            $mid = $m['customer_id'];
                            $m_contribs = $contributions[$mid] ?? [];
                            
                            $opening   = 0; // carried-in M-Koba savings (opening balance)
                            $new_pool  = 0; // NEW (non-imported) entrance + monthly
                            $makato_amt = (float) ($makato[$mid] ?? 0);

                            foreach ($m_contribs as $c) {
                                if (fb_is_ring_fenced($c['contribution_type'])) {
                                    continue; // Social Fund / membership deposit — not member savings
                                } elseif ($c['contribution_type'] == 'agm') {
                                    continue; // AGM is now a Makato (charged to the member), not money in
                                } elseif (cs_is_opening($c['mkoba_trans_id'] ?? null, $c['account'] ?? null)) {
                                    // Money carried in from M-Koba is an opening balance, not a NEW
                                    // monthly payment — shown on its own, never skimmed for the
                                    // entrance fee, and it can only reduce a deficit, never cause one.
                                    $opening += $c['amount'];
                                } elseif (in_array($c['contribution_type'], ['entrance', 'monthly', 'share'], true)) {
                                    $new_pool += $c['amount'];
                                }
                            }

                            // The member's own entrance fee, or the group's.
                            $member_entrance = cs_entrance_for($m['entrance_fee'] ?? null, $settings);
                            if ($mkoba_pays_entrance) {
                                // Switch on: M-Koba money joins the pool, so it pays the entrance
                                // fee first and the rest is spread across the months.
                                $new_pool += $opening;
                                $opening = 0;
                            }
                            // Entrance fee comes off NEW money first (never off the opening balance).
                            $entrance_paid = min($new_pool, $member_entrance);
                            $remaining_for_months = $new_pool - $entrance_paid;

                            $this_month  = date('Y-m-01');
                            // A member is only owed a target from the month they JOINED — imported
                            // members carrying an opening balance aren't charged for months before them.
                            $join_month  = !empty($m['created_at']) ? date('Y-m-01', strtotime($m['created_at'])) : null;
                            $start_month = $contribution_start_date ? date('Y-m-01', strtotime($contribution_start_date)) : null;

                            // First pass: which visible columns have actually elapsed and are owed
                            // (>= start, >= join, <= this month). Only these count toward the target
                            // and receive a monthly allocation in the grid.
                            $col_is_valid = [];
                            $valid_months_count = 0;
                            for ($i = 0; $i < $diff_months; $i++) {
                                $col = date('Y-m-01', strtotime("+$i months", $ts1));
                                $ok  = ($col <= $this_month)
                                     && (!$start_month || $col >= $start_month)
                                     && (!$join_month  || $col >= $join_month);
                                $col_is_valid[$i] = $ok;
                                if ($ok) $valid_months_count++;
                            }

                            // Grid cap for the visual spread only: with a fixed monthly, chunk the new
                            // money in monthly-sized pieces; with no fixed monthly (save-what-you-can),
                            // spread it evenly across the elapsed months so it still reads across the
                            // row instead of lumping into the last column.
                            $even_cap = $valid_months_count > 0 ? $remaining_for_months / $valid_months_count : $remaining_for_months;

                            $monthly_total = 0;
                            $monthly_by_month = array_fill(0, $diff_months, 0);
                            for ($i = 0; $i < $diff_months; $i++) {
                                $grid_cap = $col_rates[$i] > 0 ? $col_rates[$i] : $even_cap;
                                if ($col_is_valid[$i] && $remaining_for_months > 0 && $grid_cap > 0) {
                                    $allocation = min($remaining_for_months, $grid_cap);
                                    $monthly_by_month[$i] = $allocation;
                                    $monthly_total += $allocation;
                                    $remaining_for_months -= $allocation;
                                }
                            }
                            if ($remaining_for_months > 0 && $diff_months > 0) {
                                $monthly_by_month[$diff_months - 1] += $remaining_for_months;
                                $monthly_total += $remaining_for_months;
                            }

                            $total_assistance = (float)($payouts[$mid] ?? 0);
                            // Target honours the module's rule: no fixed monthly => 0 target, so an
                            // unset monthly can never fabricate a deficit.
                            $target_amt = 0.0;
                            foreach ($col_is_valid as $i => $ok) {
                                if ($ok) $target_amt += $col_rates[$i];
                            }
                            if ($mkoba_pays_entrance) {
                                $target_amt += $member_entrance; // owed first, before the months
                            }

                            // Standing (total, surplus/deficit, balance, status) comes from the shared
                            // module so the ledger, dashboard and reports can never disagree again.
                            // Opening counts toward the total, so carrying money in only reduces a
                            // deficit — it never creates one.
                            $st = cs_standing((float)$opening, (float)$new_pool, (float)$target_amt, $total_assistance, $makato_amt);
                            $total_member_contributed = $st['total'];
                            $balance                  = $st['balance'];
                            $surplus_deficit          = $st['surplus_deficit'];
                            $status_class             = $st['status'] === 'behind' ? 'text-danger' : 'text-success';
                            $ledger_rows[] = compact('m', 'idx', 'opening', 'entrance_paid', 'monthly_total', 'total_member_contributed', 'total_assistance', 'makato_amt', 'balance', 'target_amt', 'surplus_deficit', 'status_class');
                        ?>
                        <tr>
                            <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                            <td class="fw-bold">
                                <?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) ?>
                                <?php if ($m['status'] == 'suspended' || $m['status'] == 'terminated'): ?><span class="badge bg-light text-dark shadow-sm ms-1 border" style="font-size: 0.6rem;">OS</span><?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= htmlspecialchars($m['mpesa_name'] ?? '—') ?></td>
                            <td class="text-end text-success fw-semibold"><?= $opening > 0 ? fmt($opening) : '—' ?></td>
                            <td class="text-end"><?= $entrance_paid > 0 ? fmt($entrance_paid) : '—' ?></td>
                            
                            <?php foreach ($monthly_by_month as $ci => $amt): $cr = $col_rates[$ci] ?? $monthly_rate; ?>
                                <td class="text-end <?= $amt < $cr && $amt > 0 ? 'text-warning' : ($amt >= $cr ? 'text-dark' : 'text-muted') ?>"><?= $amt > 0 ? fmt($amt) : '—' ?></td>
                            <?php endforeach; ?>

                            <td class="text-end fw-bold bg-light border-start"><?= fmt($total_member_contributed) ?></td>
                            <td class="text-end text-danger"><?= $total_assistance > 0 ? fmt($total_assistance) : '—' ?></td>
                            <td class="text-end text-danger"><?= $makato_amt > 0 ? fmt($makato_amt) : '—' ?></td>
                            <td class="text-end fw-bold text-primary"><?= fmt($balance) ?></td>
                            
                            <td class="text-center bg-light small"><?= $valid_months_count ?></td>
                            <td class="text-end bg-light small"><?= fmt($target_amt) ?></td>
                            
                            <td class="text-end fw-bold <?= $status_class ?> border-start">
                                <?= ($surplus_deficit >= 0 ? '+' : '') . fmt($surplus_deficit) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <!-- ═══ CARD VIEW — Mobile Only ═══ -->
            <div class="p-3 d-md-none d-print-none vk-cards-wrapper" id="ledgerCardsWrapper">
                <?php if (empty($ledger_rows)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-file-earmark-spreadsheet fs-1 d-block mb-3"></i>
                    <p><?= $is_sw ? 'Hakuna wanachama.' : 'No members found.' ?></p>
                </div>
                <?php else: foreach ($ledger_rows as $row):
                    $lm        = $row['m'];
                    $l_surplus = $row['surplus_deficit'];
                    $l_pos     = $l_surplus >= 0;
                    $l_initials = strtoupper(substr($lm['first_name'] ?? 'U', 0, 1) . substr($lm['last_name'] ?? 'N', 0, 1));
                    $l_av_color = $l_pos
                        ? 'linear-gradient(135deg,#198754,#146c43)'
                        : 'linear-gradient(135deg,#dc3545,#b02a37)';
                    $l_search  = strtolower(($lm['first_name'] ?? '') . ' ' . ($lm['last_name'] ?? '') . ' ' . ($lm['mpesa_name'] ?? ''));
                ?>
                <div class="vk-member-card" data-search="<?= htmlspecialchars($l_search) ?>">
                    <div class="vk-card-header d-flex justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="vk-card-avatar" style="background:<?= $l_av_color ?>;"><?= $l_initials ?></div>
                            <div>
                                <div class="fw-bold text-dark" style="font-size:13px;"><?= htmlspecialchars($lm['first_name'] . ' ' . $lm['last_name']) ?></div>
                                <?php if ($lm['mpesa_name']): ?>
                                <small class="text-muted"><?= htmlspecialchars($lm['mpesa_name']) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="badge <?= $l_pos ? 'bg-success' : 'bg-danger' ?> rounded-pill px-2" style="font-size:10px;">
                            <?= ($l_pos ? '+' : '') . fmt($l_surplus) ?>
                        </span>
                    </div>
                    <div class="vk-card-body">
                        <?php if ($row['opening'] > 0): ?>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Akiba ya M-Koba' : 'Opening (M-Koba)' ?></span>
                            <span class="vk-card-value text-success fw-semibold"><?= fmt($row['opening']) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Jumla' : 'Total' ?></span>
                            <span class="vk-card-value fw-bold"><?= fmt($row['total_member_contributed']) ?></span>
                        </div>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Baki' : 'Balance' ?></span>
                            <span class="vk-card-value fw-bold text-primary"><?= fmt($row['balance']) ?></span>
                        </div>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Target' : 'Target' ?></span>
                            <span class="vk-card-value"><?= fmt($row['target_amt']) ?></span>
                        </div>
                        <?php if ($row['total_assistance'] > 0): ?>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Misaada' : 'Aid' ?></span>
                            <span class="vk-card-value text-danger">-<?= fmt($row['total_assistance']) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($row['makato_amt'] > 0): ?>
                        <div class="vk-card-row">
                            <span class="vk-card-label"><?= $is_sw ? 'Makato' : 'Deductions' ?></span>
                            <span class="vk-card-value text-danger">-<?= fmt($row['makato_amt']) ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>


    <!-- Summary or Footer can go here if needed in the future -->


<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        window.ledgerTable = $('#ledgerTable').DataTable({
            "pageLength": 25,
            "lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
            "language": {
                "lengthMenu": "<?= $is_sw ? '_MENU_' : '_MENU_' ?>",
                "search": "<?= $is_sw ? 'Tafuta:' : 'Search:' ?>",
                "info": "<?= $is_sw ? 'Inaonyesha _START_ hadi _END_ kati ya _TOTAL_' : 'Showing _START_ to _END_ of _TOTAL_' ?>",
                "paginate": {
                    "next": "<?= $is_sw ? 'Mbele' : 'Next' ?>",
                    "previous": "<?= $is_sw ? 'Nyuma' : 'Previous' ?>"
                }
            },
            "dom": '<"d-none"Bl><"d-flex flex-wrap justify-content-between align-items-center px-3 pt-3 d-print-none"f>rt<"d-flex flex-wrap justify-content-between align-items-center p-3 d-print-none"ip>',
            "drawCallback": function() {
                var term = (this.api().search() || '').toLowerCase().trim();
                $('#ledgerCardsWrapper .vk-member-card').each(function() {
                    var text = ($(this).data('search') || '').toLowerCase();
                    $(this).toggle(!term || text.includes(term));
                });
            },
            "buttons": [
                {
                    extend: 'excelHtml5',
                    title: '<?= $is_sw ? "Ledger ya Fedha" : "Financial Ledger" ?> - <?= date("d-m-Y") ?>',
                    className: 'd-none'
                },
                {
                    extend: 'pdfHtml5',
                    orientation: 'landscape',
                    pageSize: 'A4',
                    title: '<?= $is_sw ? "Ledger ya Fedha" : "Financial Ledger" ?> - <?= date("d-m-Y") ?>',
                    className: 'd-none',
                    customize: function (doc) {
                        doc.defaultStyle.fontSize = 8;
                        doc.styles.tableHeader.fontSize = 9;
                        doc.styles.tableHeader.alignment = 'center';
                        doc.content[1].table.widths = Array(doc.content[1].table.body[0].length + 1).join('*').split('');
                    }
                }
            ],
            "initComplete": function() {
                $('.dataTables_length select').addClass('form-select form-select-sm border shadow-sm').css('width', '80px');
                $('.dataTables_length').appendTo('#customLengthMenu');
            }
        });
    }

    // Print the FULL ledger: DataTables keeps only the current page in the DOM,
    // so without this a group with 26+ members would print a truncated list.
    // Expand to all rows before printing and restore the page length after.
    let __ledgerRestoreLen = null;
    window.addEventListener('beforeprint', function () {
        if (!window.ledgerTable) return;
        __ledgerRestoreLen = window.ledgerTable.page.len();
        window.ledgerTable.page.len(-1).draw();
    });
    window.addEventListener('afterprint', function () {
        if (!window.ledgerTable || __ledgerRestoreLen === null) return;
        window.ledgerTable.page.len(__ledgerRestoreLen).draw();
        __ledgerRestoreLen = null;
    });
});

function exportLedger(type) {
    if (type === 'excel') {
        window.ledgerTable.button(0).trigger();
    } else if (type === 'pdf') {
        window.ledgerTable.button(1).trigger();
    }
}
</script>

<style>
.table-responsive { overflow-x: hidden; }
#ledgerTable th, #ledgerTable td { padding: 10px 12px; }
.table-hover tbody tr:hover { background-color: rgba(13, 110, 253, 0.03); }
.dataTables_wrapper .dataTables_length select { border-radius: 5px; padding: 3px 10px; border: 1px solid #dee2e6; outline: none; }
.dataTables_wrapper .dataTables_filter input { border-radius: 5px; padding: 5px 15px; border: 1px solid #dee2e6; outline: none; margin-left: 10px; }

@media print {
    /* A 23+ column ledger cannot fit portrait A4 — the right-hand columns
       (Target, Surplus/Deficit) were spilling off the page. Print landscape. */
    @page { size: A4 landscape; }

    .table-responsive { overflow: visible !important; }
    .btn, .btn-group, form, .dataTables_length, .dataTables_filter, .dataTables_paginate, .dataTables_info { display: none !important; }
    .card { border: none !important; box-shadow: none !important; }
    .container-fluid { width: 100% !important; max-width: none !important; padding: 0 !important; }

    /* Compact enough that every column fits the landscape width. */
    #ledgerTable { font-size: 0.6rem !important; border: 1px solid #eee !important; width: 100% !important; table-layout: auto !important; }
    #ledgerTable th, #ledgerTable td { border: 1px solid #eee !important; padding: 2px 3px !important; text-align: center !important; white-space: nowrap !important; }
    /* Only the member name is allowed to wrap; everything else stays on one line. */
    #ledgerTable td:nth-child(2), #ledgerTable th:nth-child(2) { white-space: normal !important; text-align: left !important; }

    /* Repeat the two-row header on every printed page. */
    #ledgerTable thead { display: table-header-group; }
    #ledgerTable tbody tr { page-break-inside: avoid; }
    /* Light zebra striping so long member lists stay readable. */
    #ledgerTable tbody tr:nth-child(even) { background-color: #f6f8fb !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

    .text-primary { color: #000 !important; }
    .bg-light { background-color: #f9f9f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .text-end { text-align: right !important; }
}
</style>

<?php
include PRINT_FOOTER_CSS_FILE; include PRINT_FOOTER_FILE;
require_once ROOT_DIR . '/footer.php';
ob_end_flush();
?>
