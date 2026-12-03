<?php
// app/bms/customer/group_settings.php
require_once 'header.php';

// Admins (which includes the Chairperson — see includes/roles.php) plus the
// Secretary. The list that used to be here was ['Admin','Secretary','Katibu'],
// which omitted 'Chairperson' — the exact role name seed_vicoba_roles.php
// creates — so the head of the group could not open the group's own settings
// while isAdmin() treated them as an admin on every other screen. Same defect
// as app/dashboard.php had.
require_once ROOT_DIR . '/includes/roles.php';
$__secretary = in_array(strtolower(trim((string) $user_role)), ['secretary', 'katibu'], true);
if (!vk_role_is_admin($_SESSION['role_id'] ?? null, $user_role) && !$__secretary) {
    // header.php has already emitted output, so a Location header here never
    // takes effect — the caller previously got a blank shell with no
    // explanation. Say what happened instead.
    echo '<div class="container py-5"><div class="alert alert-danger">'
       . '<i class="bi bi-shield-lock me-2"></i>'
       . (($_SESSION['preferred_language'] ?? 'en') === 'sw'
            ? 'Huna ruhusa ya kufikia mipangilio ya kikundi.'
            : 'You do not have permission to view group settings.')
       . '</div><a class="btn btn-secondary" href="' . getUrl('dashboard') . '">'
       . (($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Rudi' : 'Back') . '</a></div>';
    require_once ROOT_DIR . '/footer.php';
    exit();
}

// Fetch all group settings
$settings_raw = $pdo->query("SELECT setting_key, setting_value FROM group_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

// Helper to get a setting with a default
function gs($settings, $key, $default = '') {
    return (string)($settings[$key] ?? $default);
}

// Loan types — the group's own loan rules. Empty (not an error) on a database
// that has not run the loans migration yet.
try {
    $loan_types = $pdo->query("SELECT * FROM vicoba_loan_types ORDER BY is_active DESC, name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $loan_types = [];
}
$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$lt = fn(string $en, string $sw): string => $is_sw ? $sw : $en;

// The monthly amount as it changed over time, and the late-payment rule.
require_once ROOT_DIR . '/includes/late_rules.php';
$rate_rule = cr_monthly_rule($settings_raw);
$rate_rows = is_array($rate_rule) ? $rate_rule : [];
$late = late_settings($settings_raw);
?>

<div class="row mb-0">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center py-3 px-1 border-bottom mb-4">
            <div>
                <h4 class="mb-0 fw-bold text-primary">
                    <i class="bi bi-gear-fill me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mipangilio ya Kikundi' : 'Group Settings' ?>
                </h4>
                <small class="text-muted"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Weka sheria na vigezo vya mfumo wa vikundi' : 'Configure group rules and system parameters' ?></small>
            </div>
            <!-- REMOVED ADMIN ONLY BADGE -->
        </div>
    </div>
</div>

<div id="alertBox"></div>

<form id="settingsForm" enctype="multipart/form-data">
<div class="row g-4">
    <!-- KADI 1: TAARIFA ZA KIKUNDI -->
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-people-fill me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Taarifa za Msingi za Kikundi' : 'Group Basic Information' ?></h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Jina la Kikundi' : 'Group Name' ?></label>
                        <input type="text" name="group_name" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_name')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Namba ya Usajili' : 'Registration Number' ?></label>
                        <input type="text" name="group_registration_number" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_registration_number')) ?>" placeholder="e.g. Reg/2026/001">
                    </div>
                    <div class="col-md-4">
                         <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Logo ya Kikundi' : 'Group Logo' ?></label>
                         <div class="d-flex align-items-center gap-3">
                            <div class="bg-light p-1 rounded border overflow-hidden" style="width: 50px; height: 50px;">
                                <img id="logoPreview" src="assets/images/<?= gs($settings_raw, 'group_logo', 'logo1.png') ?>" style="width:100%; height:100%; object-fit:contain;">
                            </div>
                            <input type="file" name="group_logo" class="form-control border-secondary-subtle" accept="image/*" onchange="previewFile(this)">
                         </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Tarehe ya Kuanzishwa' : 'Founded Date' ?></label>
                        <input type="date" name="group_founded_date" class="form-control border-secondary-subtle" value="<?= gs($settings_raw, 'group_founded_date') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mwanzo wa Michango' : 'Contribution Start Date' ?></label>
                        <input type="date" name="contribution_start_date" class="form-control border-secondary-subtle" value="<?= gs($settings_raw, 'contribution_start_date') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Siku ya Mkutano' : 'Meeting Day' ?></label>
                        <select name="meeting_day" class="form-select border-secondary-subtle">
                            <?php 
                            $days_sw = ['Jumatatu','Jumanne','Jumatano','Alhamisi','Ijumaa','Jumamosi','Jumapili'];
                            $days_en = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
                            foreach ($days_sw as $idx => $d_sw): 
                                $d_en = $days_en[$idx];
                            ?>
                            <option value="<?= $d_sw ?>" <?= gs($settings_raw, 'meeting_day') === $d_sw ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? $d_sw : $d_en ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mzunguko (Cycle)' : 'Cycle Type' ?></label>
                        <select name="cycle_type" id="cycle_type" class="form-select border-secondary-subtle">
                            <option value="monthly" <?= gs($settings_raw,'cycle_type') === 'monthly' ? 'selected':'' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kila Mwezi' : 'Monthly' ?></option>
                            <option value="weekly" <?= gs($settings_raw,'cycle_type') === 'weekly' ? 'selected':'' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kila Wiki' : 'Weekly' ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Sarafu (Currency)' : 'Currency' ?></label>
                        <select name="currency" class="form-select border-secondary-subtle">
                            <!-- audit M1: this group operates in TZS only; foreign currencies removed -->
                            <option value="TZS" selected>TZS - Shilingi ya Tanzania</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Idadi ya Wanachama' : 'Max Members' ?></label>
                        <input type="number" name="max_members" class="form-control border-secondary-subtle" value="<?= gs($settings_raw, 'max_members', '30') ?>">
                    </div>

                    <!-- NEW GROUP FIELDS -->
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Email ya Kikundi' : 'Group Email' ?></label>
                        <input type="email" name="group_email" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_email')) ?>" placeholder="kikundi@example.com">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Namba ya Simu' : 'Phone Number' ?></label>
                        <input type="text" name="group_phone" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_phone')) ?>" placeholder="+255...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Website' : 'Website' ?></label>
                        <input type="url" name="group_website" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_website')) ?>" placeholder="https://...">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Postal Address' : 'Postal Address' ?></label>
                        <textarea name="group_postal_address" class="form-control border-secondary-subtle" rows="2" placeholder="P.O Box..."><?= htmlspecialchars(gs($settings_raw, 'group_postal_address')) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Physical Address' : 'Physical Address' ?></label>
                        <textarea name="group_physical_address" class="form-control border-secondary-subtle" rows="2" placeholder="Building, Street..."><?= htmlspecialchars(gs($settings_raw, 'group_physical_address')) ?></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'TIN Number' : 'TIN Number' ?></label>
                        <input type="text" name="group_tin" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_tin')) ?>" placeholder="123-456-789">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'VRN Number' : 'VRN Number' ?></label>
                        <input type="text" name="group_vrn" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'group_vrn')) ?>" placeholder="400...X">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- KADI 2: MICHANGO -->
    <div class="col-12">
        <div class="card border border-primary-subtle shadow-sm h-100 rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-cash-coin me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Viwango vya Michango' : 'Contribution Rates' ?></h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3 text-start">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mchango wa Mzunguko (TZS)' : 'Cycle Contribution (TZS)' ?></label>
                        <?php
                        // No invented default in either box. They used to open on 10000 and
                        // 20000 when nothing was set, and Save stores whatever the form holds —
                        // so saving ANY setting (a new logo, say) silently gave the group a
                        // monthly target and an entrance fee it never chose, and every member's
                        // statement then skimmed that "entrance fee" off their contributions.
                        ?>
                        <input type="number" min="0" name="monthly_contribution" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'monthly_contribution')) ?>" placeholder="<?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Wazi = hakuna kiwango' : 'Blank = no fixed amount' ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kiingilio (Entrance Fee)' : 'Entrance Fee' ?></label>
                        <input type="number" min="0" name="entrance_fee" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'entrance_fee')) ?>" placeholder="<?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Wazi = hakuna ada' : 'Blank = no entrance fee' ?>">
                        <small class="text-muted"><?= $lt('A member can have their own amount, set on their profile.', 'Mwanachama anaweza kuwa na kiasi chake, kinachowekwa kwenye wasifu wake.') ?></small>
                    </div>
                    <div class="col-md-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="mkoba_pays_entrance" id="mkoba_pays_entrance" value="1" <?= (string) ($settings_raw['mkoba_pays_entrance'] ?? '0') === '1' ? 'checked' : '' ?> style="transform: scale(1.3)">
                            <label class="form-check-label ms-2 fw-bold text-dark" for="mkoba_pays_entrance"><?= $lt('M-Koba payments pay the entrance fee first', 'Malipo ya M-Koba yalipe kiingilio kwanza') ?></label>
                        </div>
                        <small class="text-muted"><?= $lt('On: money from the M-Koba statement first clears each member\'s entrance fee, and the rest goes to the monthly contributions. Off: M-Koba money is an opening balance and the entrance fee comes only from other payments.', 'Ikiwashwa: pesa za taarifa ya M-Koba zinalipa kwanza kiingilio cha kila mwanachama, kinachobaki kinaenda kwenye michango ya kila mwezi. Ikizimwa: pesa za M-Koba ni salio la kuanzia na kiingilio kinatoka kwenye malipo mengine tu.') ?></small>
                    </div>
                </div>

                <!-- Rate changes: the monthly amount as it changed over time (includes/contribution_rates.php) -->
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <div class="fw-bold text-dark"><?= $lt('Changes to the monthly amount', 'Mabadiliko ya kiwango cha mwezi') ?></div>
                            <small class="text-muted"><?= $lt('Use this when the amount changed over time, for example 5,000 from the start and 10,000 from June 2026. Each month is then measured against the amount in force that month.', 'Tumia hapa kama kiwango kilibadilika, kwa mfano 5,000 tangu mwanzo na 10,000 kuanzia Juni 2026. Kila mwezi utapimwa kwa kiwango kilichokuwepo mwezi huo.') ?></small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="addRateRow"><i class="bi bi-plus-lg me-1"></i><?= $lt('Add a change', 'Ongeza badiliko') ?></button>
                    </div>
                    <input type="hidden" name="rate_table_sent" value="1">
                    <table class="table table-sm align-middle mb-0 <?= $rate_rows ? '' : 'd-none' ?>" id="rateTable">
                        <thead class="small text-muted"><tr><th><?= $lt('From', 'Kuanzia') ?></th><th><?= $lt('Monthly amount (TZS)', 'Kiwango cha mwezi (TZS)') ?></th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($rate_rows as $ri => $rr): ?>
                            <tr>
                                <td>
                                    <?php if ($rr['from'] === null): ?>
                                        <input type="hidden" name="rate_from[]" value=""><span class="fw-semibold"><?= $lt('From the start', 'Tangu mwanzo') ?></span>
                                    <?php else: ?>
                                        <input type="month" name="rate_from[]" class="form-control form-control-sm" value="<?= htmlspecialchars($rr['from']) ?>" required>
                                    <?php endif; ?>
                                </td>
                                <td><input type="number" min="0" step="any" name="rate_amount[]" class="form-control form-control-sm" value="<?= htmlspecialchars((string) (0 + $rr['amount'])) ?>" required></td>
                                <td class="text-end"><?php if ($rr['from'] !== null): ?><button type="button" class="btn btn-sm btn-link text-danger rate-remove" title="<?= $lt('Remove', 'Ondoa') ?>"><i class="bi bi-x-lg"></i></button><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ($rate_rows): ?>
                        <small class="text-muted d-block mt-2"><i class="bi bi-info-circle me-1"></i><?= $lt('With changes saved, the Cycle Contribution above always shows the amount in force today.', 'Mabadiliko yakihifadhiwa, Mchango wa Mzunguko hapo juu huonyesha kiwango cha leo.') ?></small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- KADI 3: HISA NA MIFUKO (fund buckets — rules read by includes/fund_buckets.php) -->
    <div class="col-12">
        <div class="card border border-primary-subtle shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-pie-chart-fill me-2"></i> <?= vk_feature('shares') ? (($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hisa na Mifuko' : 'Shares & Funds') : (($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mifuko' : 'Funds') ?></h6>
            </div>
            <div class="card-body p-4 text-start">
                <div class="alert alert-primary border-primary py-2 small mb-4">
                    <i class="bi bi-info-circle-fill me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mfuko wa Jamii na Amana ya Uanachama huhifadhiwa kando — haviingii kwenye akiba ya mwanachama wala kwenye gawio. Ukiacha kiasi wazi, kanuni hiyo haitumiki.' : 'The Social Fund and the Membership Deposit are kept apart — they never count as a member\'s savings or toward a dividend. Leave an amount blank to switch that rule off.' ?>
                </div>
                <div class="row g-3">
                    <?php if (vk_feature('shares')): // the super-admin can switch Shares off for a group ?>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Bei ya Hisa Moja (TZS)' : 'Price per Share (TZS)' ?></label>
                        <input type="number" min="0" step="any" name="share_price" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'share_price')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mchango wa Mzunguko ni Hisa?' : 'Cycle Contribution Buys Shares?' ?></label>
                        <select name="shares_from_monthly" class="form-select border-secondary-subtle">
                            <option value="off" <?= gs($settings_raw, 'shares_from_monthly', 'off') !== 'on' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hapana — hisa hununuliwa kando' : 'No — shares are bought separately' ?></option>
                            <option value="on" <?= gs($settings_raw, 'shares_from_monthly') === 'on' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Ndiyo — mchango ndio hisa' : 'Yes — the contribution is the share' ?></option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mfuko wa Jamii kwa Mzunguko (TZS)' : 'Social Fund per Cycle (TZS)' ?></label>
                        <input type="number" min="0" step="any" name="social_fund_amount" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'social_fund_amount')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Amana ya Uanachama (TZS)' : 'Membership Deposit (TZS)' ?></label>
                        <input type="number" min="0" step="any" name="membership_deposit_amount" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'membership_deposit_amount')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mwaka wa Fedha Huanza' : 'Financial Year Starts' ?></label>
                        <select name="financial_year_start_month" class="form-select border-secondary-subtle">
                            <?php foreach (['January','February','March','April','May','June','July','August','September','October','November','December'] as $mi => $mn): ?>
                            <option value="<?= $mi + 1 ?>" <?= (int) gs($settings_raw, 'financial_year_start_month', '1') === $mi + 1 ? 'selected' : '' ?>><?= $mn ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (vk_feature('dividends')): ?>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Ziada ya Kugawa kama Gawio (%)' : 'Surplus Shared as Dividend (%)' ?></label>
                        <input type="number" min="0" max="100" step="any" name="dividend_distribute_pct" class="form-control border-secondary-subtle" value="<?= htmlspecialchars(gs($settings_raw, 'dividend_distribute_pct', '100')) ?>">
                        <small class="text-muted"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kinachobaki hubaki kwenye kikundi kama akiba.' : 'The rest stays in the group as reserve.' ?></small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- KADI 4: LATE-PAYMENT RULES (includes/late_rules.php, run once a day) -->
    <div class="col-12">
        <div class="card border border-primary-subtle shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-shield-lock-fill me-2"></i> <?= $lt('Late Payment Rules', 'Sheria za Kuchelewa Kulipa') ?></h6>
            </div>
            <div class="card-body p-4 text-start">
                <div class="alert alert-primary border-primary py-2 small mb-4">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <?= $lt(
                        'When switched on, the system checks every day. A member who has not paid a month\'s contribution by the fine day of the next month gets one fine. If the contribution or the fine is still unpaid after the dormant day, the member becomes Dormant, and Active again once everything is paid. Payments waiting for approval count as paid. Members a leader made Dormant are never touched.',
                        'Ikiwashwa, mfumo hukagua kila siku. Mwanachama asiyelipa mchango wa mwezi hadi siku ya faini ya mwezi unaofuata anapata faini moja. Kama mchango au faini bado havijalipwa baada ya siku ya kusitishwa, anakuwa Dormant, na anarudi Active akishalipa vyote. Malipo yanayosubiri kuidhinishwa yanahesabika kama yamelipwa. Wanachama waliowekwa Dormant na kiongozi hawaguswi.'
                    ) ?>
                </div>
                <div class="row g-3">
                    <div class="col-md-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="late_rules_enabled" id="late_rules_enabled" value="1" <?= $late['enabled'] ? 'checked' : '' ?> style="transform: scale(1.3)">
                            <label class="form-check-label ms-2 fw-bold text-dark" for="late_rules_enabled"><?= $lt('Apply the late payment rules', 'Tumia sheria za kuchelewa kulipa') ?></label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= $lt('Rules apply from', 'Sheria zinaanza mwezi') ?></label>
                        <input type="month" name="late_rules_start_ym" class="form-control border-secondary-subtle" value="<?= htmlspecialchars((string) $late['start_ym']) ?>">
                        <small class="text-muted"><?= $lt('Months before this are never fined. Blank = the month you switch it on.', 'Miezi ya kabla haitozwi faini. Wazi = mwezi unaowasha.') ?></small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= $lt('Late fine (TZS)', 'Faini ya kuchelewa (TZS)') ?></label>
                        <input type="number" min="0" step="any" name="late_fine_amount" class="form-control border-secondary-subtle" value="<?= htmlspecialchars((string) (0 + $late['fine'])) ?>">
                        <small class="text-muted"><?= $lt('Once per member per month. 0 = no fine.', 'Mara moja kwa mwanachama kwa mwezi. 0 = hakuna faini.') ?></small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= $lt('Pay by (day of next month)', 'Lipa kabla ya (siku ya mwezi unaofuata)') ?></label>
                        <input type="number" min="1" max="28" name="late_fine_day" class="form-control border-secondary-subtle" value="<?= (int) $late['fine_day'] ?>">
                        <small class="text-muted"><?= $lt('Unpaid after this day: fined.', 'Asipolipa hadi siku hii: faini.') ?></small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark"><?= $lt('Dormant after (day of next month)', 'Dormant baada ya (siku ya mwezi unaofuata)') ?></label>
                        <input type="number" min="1" max="28" name="late_dormant_day" class="form-control border-secondary-subtle" value="<?= (int) $late['dormant_day'] ?>">
                        <small class="text-muted"><?= $lt('Contribution or fine unpaid after this day: Dormant.', 'Mchango au faini haijalipwa baada ya siku hii: Dormant.') ?></small>
                    </div>
                    <div class="col-md-12 pt-2 border-top">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="sms_reminders_enabled" id="sms_reminders_enabled" value="1" <?= (string) ($settings_raw['sms_reminders_enabled'] ?? '0') === '1' ? 'checked' : '' ?> style="transform: scale(1.3)">
                            <label class="form-check-label ms-2 fw-bold text-dark" for="sms_reminders_enabled"><?= $lt('Send an SMS reminder before the pay-by day', 'Tuma SMS ya kukumbusha kabla ya siku ya mwisho wa kulipa') ?></label>
                        </div>
                        <small class="text-muted d-block mt-1"><?= $lt(
                            '3 days before the pay-by day above, each active member who is behind gets one SMS with the amount they owe (the same figure as their statement). Members who have paid get nothing. Each SMS counts toward the group\'s monthly SMS limit.',
                            'Siku 3 kabla ya siku ya mwisho wa kulipa hapo juu, kila mwanachama hai anayedaiwa anapata SMS moja yenye kiasi anachodaiwa (sawa na taarifa yake). Waliolipa hawapati. Kila SMS inahesabiwa kwenye kikomo cha SMS cha mwezi cha kikundi.'
                        ) ?></small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Save Button -->
    <div class="col-12">
        <div class="d-flex justify-content-end gap-3 py-4 border-top">
            <button type="submit" class="btn btn-primary px-5 shadow rounded-pill fw-bold" id="saveBtn">
                <i class="bi bi-save me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'HIFADHI MIPANGILIO' : 'SAVE GROUP SETTINGS' ?>
            </button>
        </div>
    </div>

</div>
</form>

<?php if (vk_feature('loans')): // the group has the Loans feature (includes/features.php) ?>
<!-- AINA ZA MIKOPO — outside the settings form: each type saves on its own -->
<div class="row g-4 mb-5">
    <div class="col-12">
        <div class="card border border-primary-subtle shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-bank me-2"></i> <?= $lt('Loan Types', 'Aina za Mikopo') ?></h6>
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" id="addLoanTypeBtn">
                    <i class="bi bi-plus-lg me-1"></i> <?= $lt('Add Loan Type', 'Ongeza Aina') ?>
                </button>
            </div>
            <div class="card-body p-4 text-start">
                <div class="alert alert-primary border-primary py-2 small mb-4">
                    <i class="bi bi-info-circle-fill me-2"></i> <?= $lt('Each loan type carries its own rules. A change here applies to new loans only — a loan already applied for keeps the rules it was given.', 'Kila aina ya mkopo ina kanuni zake. Mabadiliko hapa yanahusu mikopo mipya tu — mkopo ulioombwa tayari hubaki na kanuni zake.') ?>
                </div>
                <?php if (!$loan_types): ?>
                    <p class="text-muted mb-0"><?= $lt('No loan types yet. Add one to start lending.', 'Hakuna aina za mikopo bado. Ongeza moja ili kuanza kukopesha.') ?></p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= $lt('Name', 'Jina') ?></th>
                                <th><?= $lt('Interest / month', 'Riba / mwezi') ?></th>
                                <th><?= $lt('Max period', 'Muda wa juu') ?></th>
                                <th><?= $lt('Limit', 'Kikomo') ?></th>
                                <th><?= $lt('Guarantors', 'Wadhamini') ?></th>
                                <th><?= $lt('Late penalty', 'Adhabu ya kuchelewa') ?></th>
                                <th><?= $lt('Status', 'Hali') ?></th>
                                <th class="text-end"><?= $lt('Actions', 'Vitendo') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($loan_types as $ty):
                            $limit = [];
                            if ((float) $ty['max_share_multiple'] > 0) $limit[] = rtrim(rtrim(number_format((float) $ty['max_share_multiple'], 2), '0'), '.') . '× ' . $lt('shares', 'hisa');
                            if ($ty['max_amount'] !== null)            $limit[] = 'TZS ' . number_format((float) $ty['max_amount']);
                            $penalty = match ($ty['penalty_type']) {
                                'percent' => rtrim(rtrim(number_format((float) $ty['penalty_value'], 2), '0'), '.') . '% ' . $lt('/ month', '/ mwezi'),
                                'fixed'   => 'TZS ' . number_format((float) $ty['penalty_value']) . ' ' . $lt('/ month', '/ mwezi'),
                                default   => $lt('None', 'Hakuna'),
                            };
                        ?>
                            <tr class="<?= (int) $ty['is_active'] ? '' : 'text-muted' ?>">
                                <td class="fw-bold"><?= htmlspecialchars($ty['name']) ?>
                                    <?php if ($ty['description']): ?><div class="small text-muted fw-normal"><?= htmlspecialchars($ty['description']) ?></div><?php endif; ?>
                                </td>
                                <td><?= rtrim(rtrim(number_format((float) $ty['interest_rate'], 3), '0'), '.') ?>%
                                    <span class="small text-muted"><?= $ty['interest_type'] === 'reducing' ? $lt('reducing', 'inayopungua') : $lt('flat', 'ya kudumu') ?></span></td>
                                <td><?= (int) $ty['max_term_months'] ?> <?= $lt('months', 'miezi') ?></td>
                                <td><?= $limit ? htmlspecialchars(implode(', ', $limit)) : $lt('No limit', 'Hakuna kikomo') ?></td>
                                <td><?= (int) $ty['guarantors_required'] ?></td>
                                <td><?= htmlspecialchars($penalty) ?><?php if ($ty['penalty_type'] !== 'none' && (int) $ty['grace_days'] > 0): ?>
                                    <div class="small text-muted"><?= $lt('after', 'baada ya') ?> <?= (int) $ty['grace_days'] ?> <?= $lt('grace days', 'siku za msamaha') ?></div><?php endif; ?></td>
                                <td><span class="badge bg-<?= (int) $ty['is_active'] ? 'success' : 'secondary' ?>"><?= (int) $ty['is_active'] ? $lt('Active', 'Inatumika') : $lt('Off', 'Imezimwa') ?></span></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-outline-primary btn-sm editLoanTypeBtn" data-type="<?= htmlspecialchars(json_encode($ty), ENT_QUOTES) ?>"><i class="bi bi-pencil"></i></button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm toggleLoanTypeBtn" data-id="<?= (int) $ty['id'] ?>" title="<?= (int) $ty['is_active'] ? $lt('Switch off', 'Zima') : $lt('Switch on', 'Washa') ?>"><i class="bi bi-<?= (int) $ty['is_active'] ? 'pause-circle' : 'play-circle' ?>"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Loan type modal -->
<div class="modal fade" id="loanTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="loanTypeForm">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="loanTypeModalTitle"><?= $lt('Loan Type', 'Aina ya Mkopo') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-start">
                <input type="hidden" name="id" value="">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= $lt('Name', 'Jina') ?></label>
                        <input type="text" name="name" class="form-control" maxlength="100" required placeholder="<?= $lt('e.g. Emergency Loan', 'mf. Mkopo wa Dharura') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= $lt('Description (optional)', 'Maelezo (si lazima)') ?></label>
                        <input type="text" name="description" class="form-control" maxlength="255">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Interest (% per month)', 'Riba (% kwa mwezi)') ?></label>
                        <input type="number" name="interest_rate" class="form-control" min="0" max="100" step="any" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Interest charged on', 'Riba hutozwa kwa') ?></label>
                        <select name="interest_type" class="form-select">
                            <option value="flat"><?= $lt('The amount borrowed (flat)', 'Kiasi kilichokopwa (ya kudumu)') ?></option>
                            <option value="reducing"><?= $lt('What is still owed (reducing)', 'Deni lililobaki (inayopungua)') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Maximum period (months)', 'Muda wa juu (miezi)') ?></label>
                        <input type="number" name="max_term_months" class="form-control" min="1" max="120" step="1" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Limit: multiple of shares', 'Kikomo: mara ngapi ya hisa') ?></label>
                        <input type="number" name="max_share_multiple" class="form-control" min="0" max="100" step="any" placeholder="<?= $lt('blank = no share limit', 'wazi = hakuna kikomo') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Limit: maximum amount (TZS)', 'Kikomo: kiasi cha juu (TZS)') ?></label>
                        <input type="number" name="max_amount" class="form-control" min="0" step="any" placeholder="<?= $lt('blank = no fixed cap', 'wazi = hakuna kikomo') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Guarantors required', 'Wadhamini wanaohitajika') ?></label>
                        <input type="number" name="guarantors_required" class="form-control" min="0" max="10" step="1" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Late penalty', 'Adhabu ya kuchelewa') ?></label>
                        <select name="penalty_type" class="form-select" id="ltPenaltyType">
                            <option value="none"><?= $lt('No penalty', 'Hakuna adhabu') ?></option>
                            <option value="percent"><?= $lt('% of the overdue amount, per month', '% ya kiasi kilichochelewa, kwa mwezi') ?></option>
                            <option value="fixed"><?= $lt('Fixed amount (TZS), per month', 'Kiasi maalum (TZS), kwa mwezi') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Penalty value', 'Kiasi cha adhabu') ?></label>
                        <input type="number" name="penalty_value" class="form-control" min="0" step="any" id="ltPenaltyValue">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= $lt('Grace days before penalty', 'Siku za msamaha') ?></label>
                        <input type="number" name="grace_days" class="form-control" min="0" max="90" step="1" value="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= $lt('Cancel', 'Ghairi') ?></button>
                <button type="submit" class="btn btn-primary px-4" id="saveLoanTypeBtn"><i class="bi bi-save me-1"></i> <?= $lt('Save', 'Hifadhi') ?></button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>
<script>
function previewFile(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            $('#logoPreview').attr('src', e.target.result);
        }
        reader.readAsDataURL(input.files[0]);
    }
}
function updateDeadlineOptions() {
    const cycle = $('#cycle_type').val();
    const deadlineSelect = $('#deadline_day');
    const currentVal = deadlineSelect.data('current');
    const lang = '<?= $_SESSION['preferred_language'] ?? 'en' ?>';
    
    deadlineSelect.empty();
    
    if (cycle === 'monthly') {
        for (let i = 1; i <= 31; i++) {
            let label = lang === 'sw' ? 'Siku ya ' + i : 'Day ' + i;
            deadlineSelect.append(`<option value="${i}" ${currentVal == i ? 'selected' : ''}>${label}</option>`);
        }
    } else if (cycle === 'weekly') {
        const daysSw = ['Jumatatu', 'Jumanne', 'Jumatano', 'Alhamisi', 'Ijumaa', 'Jumamosi', 'Jumapili'];
        const daysEn = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        daysSw.forEach((day, idx) => {
            let label = lang === 'sw' ? day : daysEn[idx];
            deadlineSelect.append(`<option value="${day}" ${currentVal == day ? 'selected' : ''}>${label}</option>`);
        });
    }
}

$('#cycle_type').on('change', updateDeadlineOptions);
$(document).ready(updateDeadlineOptions);

// ── Rate changes table ──────────────────────────────────────────────────────
(function () {
    const lang = '<?= $is_sw ? 'sw' : 'en' ?>';
    const t = (en, sw) => lang === 'sw' ? sw : en;
    const $table = $('#rateTable'), $body = $table.find('tbody');
    const $cycle = $('input[name="monthly_contribution"]');
    const lockCycle = () => $cycle.prop('readonly', $body.children().length > 0);
    const row = (from) => {
        const fromCell = from === null
            ? '<input type="hidden" name="rate_from[]" value=""><span class="fw-semibold">' + t('From the start', 'Tangu mwanzo') + '</span>'
            : '<input type="month" name="rate_from[]" class="form-control form-control-sm" required>';
        const remove = from === null ? '' : '<button type="button" class="btn btn-sm btn-link text-danger rate-remove"><i class="bi bi-x-lg"></i></button>';
        return $('<tr><td>' + fromCell + '</td><td><input type="number" min="0" step="any" name="rate_amount[]" class="form-control form-control-sm" required></td><td class="text-end">' + remove + '</td></tr>');
    };
    $('#addRateRow').on('click', function () {
        if ($body.children().length === 0) {
            // The first change also records today's amount as the "from the start" row.
            const $base = row(null);
            $base.find('input[name="rate_amount[]"]').val($cycle.val());
            $body.append($base);
        }
        $body.append(row(''));
        $table.removeClass('d-none');
        lockCycle();
    });
    $body.on('click', '.rate-remove', function () {
        $(this).closest('tr').remove();
        if ($body.children().length === 1) {
            // Only "from the start" is left: that is the plain monthly amount again.
            $cycle.val($body.find('input[name="rate_amount[]"]').val());
            $body.empty();
            $table.addClass('d-none');
        }
        lockCycle();
    });
    lockCycle();
})();

$('#settingsForm').on('submit', function(e) {
    e.preventDefault();
    const btn = $('#saveBtn');
    const lang = '<?= $_SESSION['preferred_language'] ?? 'en' ?>';
    const savingText = lang === 'sw' ? 'Inahifadhi...' : 'Saving...';
    const originalText = btn.html();

    btn.prop('disabled', true).text(savingText);

    $.ajax({
        url: '<?= getUrl("actions/save_group_settings") ?>',
        type: 'POST',
        data: new FormData(this),
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(res) {
            btn.prop('disabled', false).html(originalText);
            if (res.success) {
                const title = lang === 'sw' ? 'Imehifadhiwa!' : 'Saved!';
                Swal.fire({ icon: 'success', title: title, timer: 2000, showConfirmButton: false });
            } else {
                const title = lang === 'sw' ? 'Hitilafu' : 'Error';
                Swal.fire(title, res.message, 'error');
            }
        },
        error: function() {
            btn.prop('disabled', false).html(originalText);
            const title = lang === 'sw' ? 'Hitilafu' : 'Error';
            const msg = lang === 'sw' ? 'Hitilafu ya seva.' : 'Server error.';
            Swal.fire(title, msg, 'error');
        }
    });
});
<?php if (vk_feature('loans')): ?>
// ── Loan types ───────────────────────────────────────────────────────────────
(function () {
    const modalEl = document.getElementById('loanTypeModal');
    const form    = $('#loanTypeForm');
    const lang    = '<?= $_SESSION['preferred_language'] ?? 'en' ?>';
    const url     = '<?= getUrl("actions/save_loan_type") ?>';
    const fields  = ['id', 'name', 'description', 'interest_rate', 'interest_type', 'max_term_months',
                     'max_share_multiple', 'max_amount', 'guarantors_required', 'penalty_type', 'penalty_value', 'grace_days'];

    function syncPenalty() {
        const none = $('#ltPenaltyType').val() === 'none';
        $('#ltPenaltyValue').prop('disabled', none);
        if (none) $('#ltPenaltyValue').val('');
    }
    $('#ltPenaltyType').on('change', syncPenalty);

    function openModal(type) {
        form[0].reset();
        form.find('[name=id]').val('');
        if (type) {
            fields.forEach(function (f) {
                let v = type[f];
                // Stored zeros that mean "not set" open as blank, not as a 0 to re-save.
                if ((f === 'max_share_multiple' && Number(v) === 0) || v === null) v = '';
                else if (v !== '' && !isNaN(v) && f !== 'name' && f !== 'description') v = Number(v);
                form.find('[name=' + f + ']').val(v);
            });
        }
        syncPenalty();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    $('#addLoanTypeBtn').on('click', function () { openModal(null); });
    $(document).on('click', '.editLoanTypeBtn', function () { openModal($(this).data('type')); });

    function done(res) {
        if (res && res.success) {
            Swal.fire({ icon: 'success', title: lang === 'sw' ? 'Imehifadhiwa!' : 'Saved!', timer: 1200, showConfirmButton: false })
                .then(function () { location.reload(); });
        } else {
            Swal.fire(lang === 'sw' ? 'Hitilafu' : 'Error', (res && res.message) || '', 'error');
        }
    }
    function failed(xhr) {
        done(xhr.responseJSON || { success: false, message: lang === 'sw' ? 'Hitilafu ya seva.' : 'Server error.' });
    }

    form.on('submit', function (e) {
        e.preventDefault();
        $.ajax({ url: url, type: 'POST', data: form.serialize() + '&action=save', dataType: 'json' }).done(done).fail(failed);
    });

    $(document).on('click', '.toggleLoanTypeBtn', function () {
        $.ajax({ url: url, type: 'POST', data: { action: 'toggle', id: $(this).data('id') }, dataType: 'json' }).done(done).fail(failed);
    });
})();
<?php endif; ?>
</script>

<?php require_once 'footer.php'; ?>
