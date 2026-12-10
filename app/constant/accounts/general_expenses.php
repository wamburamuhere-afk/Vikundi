<?php
// File: app/constant/accounts/general_expenses.php
// Copied from original expenses.php
ob_start();
global $pdo, $pdo_accounts;
require_once __DIR__ . '/../../../roots.php';
includeHeader();

// Permission check
requireViewPermission('expenses');
$can_create_expense  = canCreate('expenses');
$can_edit_expense    = canEdit('expenses');
$can_delete_expense  = canDelete('expenses');
$can_review_expense  = canReview('expenses');
$can_approve_expense = canApprove('expenses');
$can_mark_paid       = canMarkPaid(); // treasurer / admin — record the money actually left the account

// FETCH BRANDING (Standard System Logic)
$gs_stmt = $pdo->prepare("SELECT setting_key, setting_value FROM group_settings");
$gs_stmt->execute();
$gs_data = $gs_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$group_name = $gs_data['group_name'] ?? 'KIKUNDI';
$group_logo = $gs_data['group_logo'] ?? 'logo1.png';

$logo_path = vk_logo_file($group_logo);
$logo_base64 = '';
if (file_exists($logo_path)) {
    $logo_data = file_get_contents($logo_path);
    $logo_base64 = 'data:image/' . pathinfo($logo_path, PATHINFO_EXTENSION) . ';base64,' . base64_encode($logo_data);
}

// FETCH USER DETAILS FOR FOOTER
$u_id = $_SESSION['user_id'] ?? 0;
$user_stmt = $pdo->prepare("SELECT u.username, u.first_name, u.last_name, r.role_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = ?");
$user_stmt->execute([$u_id]);
$u_data = $user_stmt->fetch(PDO::FETCH_ASSOC);
$username = trim(($u_data['first_name'] ?? '') . ' ' . ($u_data['last_name'] ?? ''));
if (empty($username)) $username = $u_data['username'] ?? 'User';
$user_role = $u_data['role_name'] ?? 'Staff';

$lang = $_SESSION['preferred_language'] ?? 'en';
$is_sw = ($lang === 'sw');

// Upload limits for the client-side attachment guard.
require_once __DIR__ . '/../../../includes/upload_guard.php';
$post_max_bytes   = vk_ini_bytes(ini_get('post_max_size') ?: '8M');
$upload_max_bytes = vk_ini_bytes(ini_get('upload_max_filesize') ?: '2M');
$post_max_mb   = max(1, (int) floor($post_max_bytes / 1048576));
$upload_max_mb = max(1, (int) floor($upload_max_bytes / 1048576));

// Pre-select the Status filter from the URL (?status=pending) so the dashboard
// "Action Required" chip lands here showing ONLY the pending expenses.
$valid_statuses = ['pending', 'reviewed', 'approved', 'rejected'];
$preselect_status = (isset($_GET['status']) && in_array($_GET['status'], $valid_statuses, true)) ? $_GET['status'] : '';

// Categories (AGM, Uniform → T-Shirt/Shirt, leaders' own): includes/expense_categories.php.
require_once __DIR__ . '/../../../includes/expense_categories.php';
$expense_cat_tree = vk_gec_tree(vk_gec_all($pdo));

// Members for the "charge to a member" picker and the member filter.
$members_list = $pdo->query("
    SELECT customer_id, TRIM(CONCAT_WS(' ', first_name, middle_name, last_name)) AS name
      FROM customers
     WHERE (status IS NULL OR status <> 'deleted')
     ORDER BY first_name, last_name
")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container-fluid py-4" id="main-content" style="background-color: #f8f9fa; min-height: 90vh; overflow-x: hidden;">
    <?php PrintHeader::css(); ?>
    <!-- PRINT HEADER (Visible only during print) -->
    <div class="d-none d-print-block">
        <?php PrintHeader::render($pdo, $is_sw ? 'RIPOTI YA MATUMIZI YA JUMLA' : 'GENERAL EXPENSES REPORT'); ?>
    </div>

    <div class="row mb-4 no-print">
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="border-left: 5px solid #0d6efd !important;">
                <div class="card-body p-3 p-md-4 bg-white">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                        <div class="text-center text-md-start">
                            <h3 class="fw-bold mb-1 text-primary"><i class="bi bi-cart-dash-fill me-2"></i><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Matumizi Mengineyo (General)' : 'General Expenses' ?></h3>
                            <p class="text-muted mb-0 small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Simamia na urekodi matumizi mengineyo ya kikundi' : 'Manage and record other group expenses' ?></p>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <a href="<?= getUrl('expenses') ?>" class="btn btn-outline-primary rounded-pill px-3 px-md-4 shadow-sm text-dark fw-bold border-0 btn-sm btn-md-base">
                                <i class="bi bi-arrow-left me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Rambirambi' : 'Condolences' ?>
                            </a>
                            <?php if ($can_edit_expense): ?>
                            <button type="button" class="btn btn-outline-primary rounded-pill px-3 px-md-4 shadow-sm text-dark fw-bold border-0 btn-sm btn-md-base" onclick="openCategoryManager()">
                                <i class="bi bi-tags me-2"></i> <?= $is_sw ? 'Aina za Matumizi' : 'Categories' ?>
                            </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-primary d-flex align-items-center rounded-pill px-3 px-md-4 shadow-sm btn-sm btn-md-base" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                                <i class="bi bi-plus-lg me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Rekodi Matumizi' : 'Add Expense' ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4 no-print">
        <div class="col-md-3 mb-3">
            <div class="card custom-stat-card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="mb-0 fw-bold text-primary" id="stat-total-expenses">0.00</h4>
                            <p class="mb-0 text-muted small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Jumla ya Matumizi' : 'Total Expenses' ?></p>
                        </div>
                        <div class="align-self-center text-primary-light">
                            <i class="bi bi-cash-stack" style="font-size: 2rem; opacity: 0.3;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card custom-stat-card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="mb-0 fw-bold text-success" id="stat-month-total">0.00</h4>
                            <p class="mb-0 text-muted small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mwezi Huu' : 'This Month' ?></p>
                        </div>
                        <div class="align-self-center text-success-light">
                            <i class="bi bi-calendar-month" style="font-size: 2rem; opacity: 0.3;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card custom-stat-card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="mb-0 fw-bold text-info" id="stat-year-total">0.00</h4>
                            <p class="mb-0 text-muted small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mwaka Huu' : 'This Year' ?></p>
                        </div>
                        <div class="align-self-center text-info-light">
                            <i class="bi bi-calendar-year" style="font-size: 2rem; opacity: 0.3;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card custom-stat-card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 class="mb-0 fw-bold text-dark" id="stat-total-records">0</h4>
                            <p class="mb-0 text-muted small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Idadi ya Kumbukumbu' : 'Total Records' ?></p>
                        </div>
                        <div class="align-self-center text-secondary-light">
                            <i class="bi bi-receipt" style="font-size: 2rem; opacity: 0.3;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters Card -->
    <div class="card mb-4 border-0 shadow-sm no-print">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-funnel me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Vichujio na Utafutaji' : 'Filters & Search' ?></h6>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-bold small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hali (Status)' : 'Status' ?></label>
                    <select class="form-select vk-filter-select" id="statusFilter" data-placeholder="<?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Tafuta hali...' : 'Search status...' ?>">
                        <option value=""><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hali Zote' : 'All Status' ?></option>
                        <option value="pending" <?= $preselect_status === 'pending' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Inasubiri' : 'Pending' ?></option>
                        <option value="reviewed" <?= $preselect_status === 'reviewed' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Imepitiwa' : 'Reviewed' ?></option>
                        <option value="approved" <?= $preselect_status === 'approved' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Imeidhinishwa' : 'Approved' ?></option>
                        <option value="rejected" <?= $preselect_status === 'rejected' ? 'selected' : '' ?>><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Imekataliwa' : 'Rejected' ?></option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small"><?= $is_sw ? 'Mwanachama / Aina' : 'Member / Type' ?></label>
                    <select class="form-select vk-filter-select" id="memberFilter" data-placeholder="<?= $is_sw ? 'Tafuta mwanachama...' : 'Search member...' ?>">
                        <option value=""><?= $is_sw ? 'Zote (Wote)' : 'All' ?></option>
                        <option value="general"><?= $is_sw ? 'Za Kikundi (Jumla)' : 'Whole organization' ?></option>
                        <?php foreach ($members_list as $m): ?>
                            <option value="<?= (int) $m['customer_id'] ?>"><?= htmlspecialchars($m['name'] !== '' ? $m['name'] : ('Member #' . $m['customer_id'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kuanzia Tarehe' : 'Date From' ?></label>
                    <input type="date" class="form-control" id="dateFromFilter">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hadi Tarehe' : 'Date To' ?></label>
                    <input type="date" class="form-control" id="dateToFilter">
                </div>
                <div class="col-md-12 d-flex justify-content-end border-top pt-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm me-2" onclick="clearFilters()">
                        <i class="bi bi-arrow-clockwise"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Suka Upya' : 'Clear' ?>
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="applyFilters()">
                        <i class="bi bi-filter"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Tumia Vichujio' : 'Apply Filters' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Expenses Table Card -->
    <div class="card border-0 shadow-sm overflow-hidden bg-white">
        <div class="card-header bg-white py-3 border-bottom border-light no-print">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                <div class="d-flex flex-wrap align-items-center justify-content-center gap-2">
                    <button type="button" class="btn btn-white border shadow-sm btn-sm rounded-pill px-3 fw-bold" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Chapa' : 'Print' ?>
                    </button>
                    <button type="button" class="btn btn-white border shadow-sm btn-sm rounded-pill px-3 fw-bold" onclick="exportExpenses()">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Pakua' : 'Export' ?>
                    </button>
                    <div id="lenContainer" class="ms-md-2"></div>
                </div>
                <div class="d-flex align-items-center justify-content-center">
                    <h6 class="mb-0 fw-bold text-dark d-none d-lg-block me-3"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kumbukumbu za Matumizi' : 'Expense Records' ?></h6>
                    <span class="badge bg-primary-subtle text-primary py-2 px-3 border border-primary-subtle rounded-pill" id="stat-total-records-badge">
                        0 <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'kumbukumbu' : 'records' ?>
                    </span>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div id="form-message" class="mb-3"></div>
            
            <div class="table-responsive d-none d-md-block d-print-block">
                <table id="expensesTable" class="table table-hover align-middle" style="width:100%">
                    <thead class="bg-light text-muted small uppercase text-center">
                        <tr>
                            <th style="width:50px"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Nambari' : 'S/No' ?></th>
                            <th><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Tarehe' : 'Date' ?></th>
                            <th><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Maelezo' : 'Description' ?></th>
                            <th><?= $is_sw ? 'Imegharimiwa' : 'Charged To' ?></th>
                            <th><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kiasi' : 'Amount' ?></th>
                            <th><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hali' : 'Status' ?></th>
                            <th class="text-end no-print"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Vitendo' : 'Actions' ?></th>
                        </tr>
                    </thead>
                    <tbody class="small"></tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="p-3 d-md-none vk-cards-wrapper" id="expensesCardsWrapper">
                <div id="expensesCardsEmptyState" class="d-none text-center py-5">
                    <i class="bi bi-wallet2 fs-1 text-muted d-block mb-3"></i>
                    <p class="text-muted mb-0"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hakuna rekodi zilizopatikana.' : 'No records found.' ?></p>
                </div>
            </div>

            <!-- Mobile Prev / Next — after card view, mobile only -->
            <div class="d-flex d-md-none justify-content-end align-items-center gap-2 px-3 py-2 border-top">
                <button class="btn btn-sm btn-outline-secondary px-3 fw-semibold" id="expensePrevBtn" onclick="expenseTablePage('previous')" disabled>
                    <i class="bi bi-chevron-left"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Nyuma' : 'Prev' ?>
                </button>
                <span class="text-muted small" id="expensePageInfo" style="min-width:48px;text-align:center;">1 / 1</span>
                <button class="btn btn-sm btn-primary px-3 fw-semibold" id="expenseNextBtn" onclick="expenseTablePage('next')">
                    <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Mbele' : 'Next' ?> <i class="bi bi-chevron-right"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Section (Same as expenses.php) -->
<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title" id="addExpenseModalLabel">
                    <i class="bi bi-plus-circle me-2"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Ongeza Matumizi Mapya' : 'Add New Expense' ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addExpenseForm">
                <div class="modal-body p-4 bg-light-subtle">
                    <div id="add-expense-message" class="mb-3"></div>
                    <div class="row g-3">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Tarehe ya Matumizi' : 'Expense Date' ?> <span class="text-danger">*</span></label>
                            <input type="date" class="form-control shadow-sm border-0" name="expense_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold text-dark" id="amountLabel"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Kiasi' : 'Amount' ?> <span class="text-danger">*</span></label>
                            <div class="input-group shadow-sm">
                                <span class="input-group-text border-0 bg-white">TZS</span>
                                <input type="number" class="form-control border-0" name="amount" id="expenseAmount" step="0.01" min="0" required placeholder="0.00">
                            </div>
                            <small class="text-muted d-none" id="chargeTotal"></small>
                        </div>

                        <!-- Category (optional). One "charged to members" (e.g. AGM, Uniform) takes many
                             members, one amount each, and cuts each member's balance once approved (Makato). -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold text-dark"><i class="bi bi-tags me-1"></i><?= $is_sw ? 'Aina ya Matumizi' : 'Category' ?></label>
                            <select class="form-select shadow-sm border-0" name="category_id" id="expenseCategory">
                                <option value="" data-charge="0" data-children="[]"><?= $is_sw ? '— Matumizi ya kawaida (bila aina) —' : '— General (no category) —' ?></option>
                                <?php foreach ($expense_cat_tree as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" data-charge="<?= (int) $c['charge_member'] ?>" data-children="<?= htmlspecialchars(json_encode($c['children'])) ?>"><?= htmlspecialchars($c['name']) ?><?= $c['charge_member'] ? ($is_sw ? ' (inakatwa kwa mwanachama)' : ' (charged to members)') : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3 d-none" id="subcategoryWrap">
                            <label class="form-label small fw-bold text-dark"><?= $is_sw ? 'Kipengele' : 'Sub-category' ?> <span class="text-danger">*</span></label>
                            <select class="form-select shadow-sm border-0" name="subcategory_id" id="expenseSubcategory"></select>
                        </div>

                        <!-- Members charged (category "charged to members"): search, tick, or select all. -->
                        <div class="col-12 mb-3 d-none" id="chargeMembersWrap">
                            <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-people me-1"></i><?= $is_sw ? 'Wanachama wanaokatwa' : 'Members charged' ?> <span class="text-danger">*</span></span>
                                <span class="badge bg-primary rounded-pill" id="chargeCount">0</span>
                            </label>
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input type="search" class="form-control" id="chargeSearch" autocomplete="off" placeholder="<?= $is_sw ? 'Tafuta jina...' : 'Search name...' ?>">
                                <button type="button" class="btn btn-outline-primary" id="chargeAll"><?= $is_sw ? 'Chagua wote' : 'Select all' ?></button>
                                <button type="button" class="btn btn-outline-secondary" id="chargeNone"><?= $is_sw ? 'Ondoa wote' : 'Clear' ?></button>
                            </div>
                            <div class="bg-white border rounded-3 px-2" style="max-height:240px;overflow-y:auto;" id="chargeList">
                                <?php foreach ($members_list as $m): $nm = $m['name'] !== '' ? $m['name'] : ('Member #' . $m['customer_id']); ?>
                                <div class="form-check py-1 border-bottom charge-row" data-name="<?= htmlspecialchars(mb_strtolower($nm)) ?>">
                                    <input class="form-check-input charge-box" type="checkbox" value="<?= (int) $m['customer_id'] ?>" id="chg<?= (int) $m['customer_id'] ?>">
                                    <label class="form-check-label small" for="chg<?= (int) $m['customer_id'] ?>"><?= htmlspecialchars($nm) ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <!-- Sent as one field (ids joined), so a big group never hits PHP's field limit. -->
                            <input type="hidden" name="member_ids" id="chargeIds">
                            <small class="text-muted"><?= $is_sw ? '"Chagua wote" huchagua wanaolingana na utafutaji. Kila mmoja atakatwa kiasi hicho baada ya matumizi kuidhinishwa.' : '"Select all" picks those matching the search. Each is charged this amount once the expense is approved.' ?></small>
                        </div>

                        <!-- Charge to a specific member (optional) -->
                        <div class="col-12 mb-3" id="singleMemberWrap">
                            <label class="form-label small fw-bold text-dark"><i class="bi bi-person me-1"></i><?= $is_sw ? 'Mgharimie Mwanachama (si lazima)' : 'Charge to a Member (optional)' ?></label>
                            <select class="form-select shadow-sm border-0" name="member_id" id="expenseMemberSelect" data-placeholder="<?= $is_sw ? 'Acha wazi kwa matumizi ya kikundi' : 'Leave blank for a whole-organization expense' ?>">
                                <option value=""><?= $is_sw ? '— Matumizi ya Kikundi (Jumla) —' : '— Whole organization (General) —' ?></option>
                                <?php foreach ($members_list as $m): ?>
                                    <option value="<?= (int) $m['customer_id'] ?>"><?= htmlspecialchars($m['name'] !== '' ? $m['name'] : ('Member #' . $m['customer_id'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted"><?= $is_sw ? 'Ukimchagua mwanachama, gharama hii itahesabiwa kwake.' : 'Pick a member to record this as that member’s expense.' ?></small>
                        </div>

                        <!-- Attachments Section -->
                        <div class="col-12 mb-3">
                            <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-paperclip me-1"></i><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Nyaraka za Ambatisho (Risiti, n.k)' : 'Supporting Documents (Receipts, etc)' ?></span>
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2" id="add_attachment_btn" style="font-size: 0.75rem;">
                                    <i class="bi bi-plus-circle me-1"></i> <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Ongeza Nyingine' : 'Add Another' ?>
                                </button>
                            </label>
                            <div id="attachments_wrapper">
                                <div class="attachment-row row g-2 mb-2 bg-white p-2 rounded-3 border-dashed">
                                    <div class="col-md-5">
                                        <input type="text" class="form-control form-control-sm border-0 bg-light" name="attachment_names[]" placeholder="<?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Jina la hati (mfano: Risiti)' : 'Doc name (e.g. Receipt)' ?>">
                                    </div>
                                    <div class="col-md-7">
                                        <input type="file" class="form-control form-control-sm border-0" name="attachments[]">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 mb-3">
                            <label class="form-label small fw-bold text-dark"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Maelezo / Matumizi ya nini?' : 'Description / What was this for?' ?> <span class="text-danger">*</span></label>
                            <textarea class="form-control shadow-sm border-0" name="description" rows="3" required placeholder="<?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Andika matumizi haya yalikuwa ya nini...' : 'What was this expense for?' ?>"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Ghairi' : 'Cancel' ?></button>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm">
                        <i class="bi bi-check-circle me-1"></i> <span id="btnText"><?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'Hifadhi Matumizi' : 'Save Expense' ?></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../../includes/expense_edit_dialog.php'; // vkEditExpense(): edit while Pending ?>
<script>
const isSw = <?= ($_SESSION['preferred_language'] ?? 'en') === 'sw' ? 'true' : 'false' ?>;

$(document).ready(function() {

    // Searchable Status filter: click to open, type to search the options.
    if ($.fn.select2) {
        $('.vk-filter-select').each(function () {
            $(this).select2({
                width: '100%',
                placeholder: $(this).data('placeholder') || 'Search...',
                allowClear: true
            });
        });
        // Auto-apply (reload the server-side table) as soon as a status is chosen/cleared.
        $('.vk-filter-select').on('select2:select select2:clear', function () {
            if (typeof applyFilters === 'function') applyFilters();
        });
        // Searchable member picker inside the Add Expense modal.
        $('#expenseMemberSelect').select2({
            width: '100%',
            placeholder: $('#expenseMemberSelect').data('placeholder') || 'Select...',
            allowClear: true,
            dropdownParent: $('#addExpenseModal')
        });
    }

    const table = $('#expensesTable').DataTable({
        responsive: true,
        serverSide: true,
        processing: true,
        ajax: {
            url: '/api/get_general_expenses',
            data: d => {
                d.status = $('#statusFilter').val();
                d.date_from = $('#dateFromFilter').val();
                d.date_to = $('#dateToFilter').val();
                var mf = $('#memberFilter').val();
                if (mf === 'general') { d.scope = 'general'; }
                else if (mf) { d.member_id = mf; }
            },
            dataSrc: json => {
                $('#stat-total-expenses').text(formatCurrency(json.totalExpenses));
                $('#stat-month-total').text(formatCurrency(json.monthTotal));
                $('#stat-year-total').text(formatCurrency(json.yearTotal));
                $('#stat-total-records').text(json.recordsTotal);
                $('#stat-total-records-badge').text(json.recordsTotal + ' ' + (isSw ? 'kumbukumbu' : 'records'));
                return json.data;
            }
        },
        columns: [
            { data: null, render: (d, t, r, m) => `<strong>${m.row + 1}</strong>` },
            { data: 'expense_date', render: d => `<strong>${new Date(d).toLocaleDateString()}</strong>` },
            { data: 'description' },
            { data: null, render: (d, t, r) => renderChargedTo(r) },
            { data: 'amount', render: d => `<strong class="text-danger">${formatCurrency(d)}</strong>` },
            { data: 'status', render: d => `<span class="badge bg-${getStatusBadgeClass(d)}">${vkEsc(d ? d.charAt(0).toUpperCase()+d.slice(1) : 'Pending')}</span>` }, // XSS-005
            {
                data: null, className: 'text-end',
                render: (d, t, r) => `
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="bi bi-gear"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li><a class="dropdown-item fw-bold text-primary" href="<?= getUrl('general_expense_view') ?>?id=${r.id}"><i class="bi bi-eye-fill me-1"></i> ${isSw?'Maelezo':'View Details'}</a></li>
                            <li><a class="dropdown-item" href="<?= getUrl('print_general_expense') ?>?id=${r.id}" target="_blank"><i class="bi bi-printer me-1"></i> ${isSw?'Chapa':'Print'}</a></li>
                            ${(r.status==='pending' && <?= $can_edit_expense ? 'true' : 'false' ?>) ? `<li><a class="dropdown-item" href="javascript:void(0)" onclick="editGeneralExpense(${r.id})"><i class="bi bi-pencil-square me-1"></i> ${isSw?'Hariri':'Edit'}</a></li>` : ''}
                            ${(r.status==='pending' && <?= $can_review_expense ? 'true' : 'false' ?>) ? `<li><hr class="dropdown-divider my-1"></li><li><a class="dropdown-item fw-bold text-primary" href="javascript:void(0)" onclick="reviewGeneralExpense(${r.id})"><i class="bi bi-clipboard-check me-1"></i> ${isSw?'Pitia':'Mark Reviewed'}</a></li>` : ''}
                            ${(r.status==='reviewed' && <?= $can_approve_expense ? 'true' : 'false' ?>) ? `<li><a class="dropdown-item fw-bold text-success" href="javascript:void(0)" onclick="approveGeneralExpense(${r.id})"><i class="bi bi-check-circle me-1"></i> ${isSw?'Idhinisha':'Approve'}</a></li>` : ''}
                            ${(r.status==='approved' && <?= $can_mark_paid ? 'true' : 'false' ?>) ? `<li><a class="dropdown-item fw-bold text-primary" href="javascript:void(0)" onclick="markExpensePaid('general', ${r.id})"><i class="bi bi-cash-coin me-1"></i> ${isSw?'Thibitisha Malipo':'Mark as Paid'}</a></li>` : ''}
                            <li><hr class="dropdown-divider my-1"></li><li><a class="dropdown-item text-danger" href="javascript:void(0)" onclick="confirmDeleteGeneralExpense(${r.id})"><i class="bi bi-trash me-1"></i> ${isSw?'Futa':'Delete'}</a></li>
                        </ul>
                    </div>
                `
            }
        ],
        drawCallback: function() { renderExpenseCards(this.api()); updateExpensePageInfo(); },
        dom: 'lrtp',
        initComplete: function() {
            $('.dataTables_length').appendTo('#lenContainer');
            $('.dataTables_length select').addClass('form-select-sm border-0 shadow-sm bg-white').css('width', 'auto');
        },
        language: {
            lengthMenu: isSw ? "Onyesha _MENU_" : "Show _MENU_",
            paginate: { next: '>', previous: '<' },
            processing: isSw ? "Inachakata..." : "Processing..."
        }
    });

    $('#add_attachment_btn').on('click', function() {
        const row = `
            <div class="attachment-row row g-2 mb-2 bg-white p-2 rounded-3 border-dashed">
                <div class="col-md-5">
                    <input type="text" class="form-control form-control-sm border-0 bg-light" name="attachment_names[]" placeholder="${isSw ? 'Jina la hati' : 'Doc name'}">
                </div>
                <div class="col-md-6">
                    <input type="file" class="form-control form-control-sm border-0" name="attachments[]">
                </div>
                <div class="col-md-1 text-end">
                    <button type="button" class="btn btn-sm text-danger remove-attachment p-0 m-0"><i class="bi bi-x-circle-fill"></i></button>
                </div>
            </div>
        `;
        $('#attachments_wrapper').append(row);
    });

    $(document).on('click', '.remove-attachment', function() {
        $(this).closest('.attachment-row').remove();
    });

    const FILE_MAX = <?= (int) $upload_max_bytes ?>, FILE_MAX_MB = <?= (int) $upload_max_mb ?>, POST_MAX = <?= (int) $post_max_bytes ?>, POST_MAX_MB = <?= (int) $post_max_mb ?>;
    // ── Category / sub-category / members charged (Makato) ─────────────────
    function chargeMode() { return $('#expenseCategory option:selected').data('charge') == 1; }
    function updateChargeTotal() {
        const n = $('.charge-box:checked').length;
        $('#chargeCount').text(n);
        const each = parseFloat($('#expenseAmount').val()) || 0;
        if (chargeMode()) {
            $('#chargeTotal').removeClass('d-none').text((isSw ? 'Jumla: ' : 'Total: ') + n + ' × ' + each.toLocaleString() + ' = TSh ' + (n * each).toLocaleString());
        } else {
            $('#chargeTotal').addClass('d-none');
        }
    }
    function applyCategory() {
        const $opt = $('#expenseCategory option:selected');
        let kids = $opt.data('children') || [];
        if (typeof kids === 'string') { try { kids = JSON.parse(kids); } catch (e) { kids = []; } }
        const $sub = $('#expenseSubcategory').empty();
        if (kids.length) {
            $sub.append($('<option>', { value: '', text: isSw ? '— Chagua —' : '— Choose —' }));
            kids.forEach(k => $sub.append($('<option>', { value: k.id, text: k.name })));
            $('#subcategoryWrap').removeClass('d-none');
        } else {
            $('#subcategoryWrap').addClass('d-none');
        }
        const charge = chargeMode();
        $('#chargeMembersWrap').toggleClass('d-none', !charge);
        $('#singleMemberWrap').toggleClass('d-none', charge);
        $('#amountLabel').html((charge ? (isSw ? 'Kiasi kwa kila mwanachama' : 'Amount per member') : (isSw ? 'Kiasi' : 'Amount')) + ' <span class="text-danger">*</span>');
        updateChargeTotal();
    }
    $('#expenseCategory').on('change', applyCategory);
    $('#expenseAmount').on('input', updateChargeTotal);
    $(document).on('change', '.charge-box', updateChargeTotal);
    $('#chargeSearch').on('input', function () {
        const q = $(this).val().trim().toLowerCase();
        $('.charge-row').each(function () { $(this).toggleClass('d-none', q !== '' && !String($(this).data('name')).includes(q)); });
    });
    $('#chargeAll').on('click', function () { $('.charge-row:not(.d-none) .charge-box').prop('checked', true); updateChargeTotal(); });
    $('#chargeNone').on('click', function () { $('.charge-box').prop('checked', false); updateChargeTotal(); });

    $('#addExpenseForm').on('submit', function(e) {
        e.preventDefault();
        if (chargeMode()) {
            const ids = $('.charge-box:checked').map(function () { return this.value; }).get();
            if (!ids.length) { Swal.fire('Error', isSw ? 'Chagua angalau mwanachama mmoja.' : 'Pick at least one member.', 'error'); return; }
            if ($('#expenseSubcategory option').length && !$('#expenseSubcategory').val()) { Swal.fire('Error', isSw ? 'Chagua kipengele.' : 'Pick a sub-category.', 'error'); return; }
            $('#chargeIds').val(ids.join(','));
        } else {
            $('#chargeIds').val('');
        }
        // Guard against the server's upload limits so a too-big file gives a
        // clear message instead of a silent drop (PHP empties $_POST when exceeded).
        let _tot = 0, _big = [];
        $(this).find('input[type=file]').each(function(){ if(this.files){ for(const f of this.files){ _tot += f.size; if(FILE_MAX>0 && f.size>FILE_MAX) _big.push(f.name); } } });
        if(_big.length){ Swal.fire('Error', (isSw?'Faili kubwa mno (zaidi ya ':'File too large (over ')+FILE_MAX_MB+'MB): '+_big.join(', '), 'error'); return; }
        if(POST_MAX>0 && _tot>POST_MAX-1048576){ Swal.fire('Error', (isSw?'Jumla ya nyaraka ni kubwa mno. Ukomo ni ':'Total attachments too large. Limit is ')+POST_MAX_MB+'MB.', 'error'); return; }
        const $btn = $(this).find('button[type="submit"]');
        const originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Saving...');

        const formData = new FormData(this);
        
        $.ajax({
            url: '/api/add_general_expense',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: response => {
                if (response.success) {
                    Swal.fire(isSw?'Imefanikiwa':'Success', response.message, 'success');
                    $('#addExpenseModal').modal('hide');
                    table.ajax.reload();
                    
                    // Reset Form
                    $('#addExpenseForm')[0].reset();
                    $('#expenseMemberSelect').val('').trigger('change');
                    $('.charge-box').prop('checked', false); $('#chargeSearch').val('').trigger('input');
                    applyCategory();
                    $('#attachments_wrapper').html(`
                        <div class="attachment-row row g-2 mb-2 bg-white p-2 rounded-3 border-dashed">
                            <div class="col-md-5">
                                <input type="text" class="form-control form-control-sm border-0 bg-light" name="attachment_names[]" placeholder="${isSw ? 'Jina la hati (mfano: Risiti)' : 'Doc name (e.g. Receipt)'}">
                            </div>
                            <div class="col-md-7">
                                <input type="file" class="form-control form-control-sm border-0" name="attachments[]">
                            </div>
                        </div>
                    `);
                } else {
                    Swal.fire('Error', response.message, 'error');
                }
                $btn.prop('disabled', false).html(originalHtml);
            },
            error: function() {
                Swal.fire('Error', 'An unexpected error occurred.', 'error');
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });
});

window.expenseTablePage = function(dir) { $('#expensesTable').DataTable().page(dir).draw('page'); };

function updateExpensePageInfo() {
    var api = $('#expensesTable').DataTable();
    var info = api.page.info();
    $('#expensePageInfo').text((info.page + 1) + ' / ' + (info.pages || 1));
    $('#expensePrevBtn').prop('disabled', info.page === 0);
    $('#expenseNextBtn').prop('disabled', info.page >= info.pages - 1);
}

function applyFilters() { $('#expensesTable').DataTable().ajax.reload(); }
function clearFilters() { $('#statusFilter, #memberFilter').val('').trigger('change.select2'); $('#dateFromFilter, #dateToFilter').val(''); applyFilters(); }
function formatCurrency(v) { return parseFloat(v).toLocaleString('en-US', {minimumFractionDigits: 2}); }
function getStatusBadgeClass(s) {
    return s === 'paid' ? 'primary' : s === 'approved' ? 'success' : s === 'pending' ? 'warning' : s === 'rejected' ? 'danger' : 'secondary';
}
// "Charged To": a specific member (badge) or the whole organisation.
function renderChargedTo(r) {
    var name = (r.member_name || '').trim();
    var cat = r.category_name ? '<div class="small text-primary"><i class="bi bi-tag me-1"></i>' + vkEscape(r.category_name + (r.subcategory_name ? ' › ' + r.subcategory_name : '')) + '</div>' : '';
    if (parseInt(r.member_count) > 0) {
        return '<span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2"><i class="bi bi-people-fill me-1"></i>'
             + r.member_count + (isSw ? ' wanachama × ' : ' members × ') + formatCurrency(r.amount_each || 0) + '</span>' + cat;
    }
    if (r.member_id && name) {
        return '<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2"><i class="bi bi-person-fill me-1"></i>' + vkEscape(name) + '</span>';
    }
    return '<span class="text-muted"><i class="bi bi-people me-1"></i>' + (isSw ? 'Kikundi (Jumla)' : 'Organization') + '</span>' + cat;
}
function _geListPost(url, id, msg) {
    Swal.fire({ title: msg, didOpen: () => Swal.showLoading() });
    $.post(url, { id: id }, function(r) {
        if (r.success) {
            Swal.fire({ icon:'success', title:'Done', text:r.message, timer:1400, showConfirmButton:false })
                .then(() => $('#expensesTable').DataTable().ajax.reload());
        } else { Swal.fire('Error', r.message, 'error'); }
    }, 'json').fail(() => Swal.fire('Error', 'Server error', 'error'));
}
// ── Categories manager (leaders): add, rename, switch off, "charged to members" ──
const GEC_URL = '<?= getUrl("api/manage_expense_categories") ?>';
function gecPost(data) {
    return $.post(GEC_URL, data, null, 'json').then(r => {
        if (!r.success) { Swal.showValidationMessage(r.message); return null; }
        return r.data;
    }, () => { Swal.showValidationMessage('Server error'); return null; });
}
function gecRender(tree) {
    const esc = vkEscape;
    let h = '<div class="text-start small" style="max-height:55vh;overflow-y:auto;">';
    if (!tree.length) h += '<p class="text-muted">' + (isSw ? 'Hakuna aina bado.' : 'No categories yet.') + '</p>';
    tree.forEach(c => {
        const off = c.status !== 'active';
        h += '<div class="border rounded-3 p-2 mb-2' + (off ? ' bg-light text-muted' : '') + '">'
           + '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">'
           + '<strong>' + esc(c.name) + (off ? ' <span class="badge bg-secondary">' + (isSw ? 'Imezimwa' : 'Off') + '</span>' : '') + '</strong>'
           + '<div class="btn-group btn-group-sm">'
           + '<button type="button" class="btn btn-outline-secondary" onclick="gecRename(' + c.id + ',' + esc(JSON.stringify(c.name)).replace(/"/g, '&quot;') + ')" title="' + (isSw ? 'Badilisha jina' : 'Rename') + '"><i class="bi bi-pencil"></i></button>'
           + '<button type="button" class="btn btn-outline-' + (off ? 'success' : 'danger') + '" onclick="gecDo({action:\'toggle\',id:' + c.id + '})">' + (off ? (isSw ? 'Washa' : 'On') : (isSw ? 'Zima' : 'Off')) + '</button>'
           + '<button type="button" class="btn btn-outline-primary" onclick="gecAddSub(' + c.id + ')" title="' + (isSw ? 'Ongeza kipengele' : 'Add sub-category') + '"><i class="bi bi-plus"></i></button>'
           + '</div></div>'
           + '<div class="form-check form-switch mt-1"><input class="form-check-input" type="checkbox" id="gecCharge' + c.id + '"' + (c.charge_member == 1 ? ' checked' : '')
           + ' onchange="gecDo({action:\'charge\',id:' + c.id + ',charge_member:this.checked?1:0})"><label class="form-check-label" for="gecCharge' + c.id + '">'
           + (isSw ? 'Inakatwa kwa mwanachama (Makato)' : 'Charged to members (Makato)') + '</label></div>';
        (c.children || []).forEach(k => {
            const koff = k.status !== 'active';
            h += '<div class="d-flex justify-content-between align-items-center ms-3 py-1 border-top' + (koff ? ' text-muted' : '') + '">'
               + '<span>› ' + esc(k.name) + (koff ? ' <span class="badge bg-secondary">' + (isSw ? 'Imezimwa' : 'Off') + '</span>' : '') + '</span>'
               + '<div class="btn-group btn-group-sm">'
               + '<button type="button" class="btn btn-outline-secondary" onclick="gecRename(' + k.id + ',' + esc(JSON.stringify(k.name)).replace(/"/g, '&quot;') + ')"><i class="bi bi-pencil"></i></button>'
               + '<button type="button" class="btn btn-outline-' + (koff ? 'success' : 'danger') + '" onclick="gecDo({action:\'toggle\',id:' + k.id + '})">' + (koff ? (isSw ? 'Washa' : 'On') : (isSw ? 'Zima' : 'Off')) + '</button>'
               + '</div></div>';
        });
        h += '</div>';
    });
    h += '</div><hr><div class="text-start small"><label class="fw-bold mb-1">' + (isSw ? 'Ongeza aina mpya' : 'Add a new category') + '</label>'
       + '<input id="gecNewName" class="form-control form-control-sm mb-1" maxlength="80" placeholder="' + (isSw ? 'mf. Sherehe' : 'e.g. Party') + '">'
       + '<div class="form-check"><input class="form-check-input" type="checkbox" id="gecNewCharge"><label class="form-check-label" for="gecNewCharge">'
       + (isSw ? 'Inakatwa kwa mwanachama (Makato)' : 'Charged to members (Makato)') + '</label></div>'
       + '<button type="button" class="btn btn-primary btn-sm mt-1" onclick="gecDo({action:\'add\',name:$(\'#gecNewName\').val(),charge_member:$(\'#gecNewCharge\').is(\':checked\')?1:0})">'
       + '<i class="bi bi-plus-lg me-1"></i>' + (isSw ? 'Ongeza' : 'Add') + '</button></div>';
    return h;
}
let gecChanged = false;
function gecShow(tree) {
    Swal.fire({
        title: isSw ? 'Aina za Matumizi' : 'Expense Categories',
        html: gecRender(tree), width: 640, showConfirmButton: true,
        confirmButtonText: isSw ? 'Funga' : 'Close'
    }).then(() => { if (gecChanged) location.reload(); });
}
function openCategoryManager() {
    $.post(GEC_URL, { action: 'list' }, r => { if (r.success) gecShow(r.data); else Swal.fire('Error', r.message, 'error'); }, 'json')
     .fail(() => Swal.fire('Error', 'Server error', 'error'));
}
function gecDo(data) {
    Swal.resetValidationMessage();
    gecPost(data).then(tree => { if (tree) { gecChanged = true; Swal.update({ html: gecRender(tree) }); } });
}
function gecRename(id, current) {
    const n = prompt(isSw ? 'Jina jipya:' : 'New name:', current);
    if (n !== null && n.trim() !== '' && n !== current) gecDo({ action: 'rename', id: id, name: n });
}
function gecAddSub(parentId) {
    const n = prompt(isSw ? 'Jina la kipengele (mf. Kofia):' : 'Sub-category name (e.g. Cap):', '');
    if (n !== null && n.trim() !== '') gecDo({ action: 'add', parent_id: parentId, name: n });
}
function editGeneralExpense(id) {
    const r = $('#expensesTable').DataTable().rows().data().toArray().find(x => parseInt(x.id) === id);
    if (!r) return;
    vkEditExpense({
        url: '<?= getUrl("api/update_general_expense") ?>', id: id, isSw: isSw, descRequired: true,
        // Charged to members: the amount edited is the amount per member.
        date: r.expense_date, amount: parseInt(r.member_count) > 0 ? r.amount_each : r.amount, description: r.description,
        onDone: () => $('#expensesTable').DataTable().ajax.reload(null, false)
    });
}
function reviewGeneralExpense(id) {
    Swal.fire({ title: isSw?'Pitia gharama hii?':'Mark as Reviewed?', icon:'question', showCancelButton:true,
        confirmButtonText: isSw?'Ndio':'Yes, Reviewed'
    }).then(r => { if (r.isConfirmed) _geListPost('<?= getUrl("api/review_general_expense") ?>', id, isSw?'Inatuma...':'Submitting...'); });
}
function approveGeneralExpense(id) {
    Swal.fire({ title: isSw?'Idhinisha gharama hii?':'Approve Expense?',
        text: isSw?'Salio la kikundi litapunguzwa.':'Group balance will be deducted.',
        icon: 'warning', showCancelButton: true,
        confirmButtonText: isSw?'Ndio, Idhinisha':'Yes, Approve', confirmButtonColor:'#198754'
    }).then(r => {
        if (r.isConfirmed) _geListPost('<?= getUrl("api/approve_general_expense") ?>', id, isSw?'Inaidhinisha...':'Approving...');
    });
}
function markExpensePaid(type, id) {
    Swal.fire({ title: isSw?'Thibitisha kuwa imelipwa?':'Confirm it was paid out?',
        text: isSw?'Inarekodi kwamba pesa imetoka kwenye akaunti.':'Records that the money actually left the account.',
        icon:'question', showCancelButton:true,
        confirmButtonText: isSw?'Ndio, Imelipwa':'Yes, Paid', confirmButtonColor:'#0d6efd'
    }).then(r => {
        if (!r.isConfirmed) return;
        Swal.fire({ title: isSw?'Inahifadhi...':'Saving...', didOpen: () => Swal.showLoading() });
        $.post('<?= getUrl("actions/mark_expense_paid") ?>', { type: type, id: id }, function(res){
            if (res.success) {
                Swal.fire({ icon:'success', title:'Done', text:res.message, timer:1400, showConfirmButton:false })
                    .then(() => $('#expensesTable').DataTable().ajax.reload());
            } else { Swal.fire('Error', res.message, 'error'); }
        }, 'json').fail(() => Swal.fire('Error', 'Server error', 'error'));
    });
}
function confirmDeleteGeneralExpense(id) {
    Swal.fire({
        title: isSw ? 'Una uhakika?' : 'Are you sure?',
        text: isSw ? 'Rekodi hii itafutwa kabisa!' : 'This record will be deleted permanently!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: isSw ? 'Ndiyo, Futa' : 'Yes, delete it!',
        cancelButtonText: isSw ? 'Hapana' : 'No'
    }).then((result) => {
        if (result.isConfirmed) {
            $.post('/api/delete_general_expense', { id: id }, function(res) {
                if (res.success) {
                    Swal.fire({ icon: 'success', title: isSw ? 'Imefutwa!' : 'Deleted!', text: res.message, timer: 2000 });
                    $('#expensesTable').DataTable().ajax.reload();
                }
            });
        }
    });
}

function vkEscape(s) {
    if (s === null || s === undefined) return '—';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function renderExpenseCards(api) {
    var $wrapper = $('#expensesCardsWrapper');
    var $empty   = $('#expensesCardsEmptyState');
    
    // Clear existing cards
    $wrapper.find('.vk-member-card').remove();
    
    var rows = api.rows({ page: 'current' }).data();
    if (rows.length === 0) { 
        $empty.removeClass('d-none'); 
        return; 
    }
    
    $empty.addClass('d-none');
    var html = '';
    
    rows.each(function(d) {
        var status = d.status || 'pending';
        var id     = parseInt(d.id);
        var amount = formatCurrency(d.amount);
        var badge  = getStatusBadgeClass(status);
        var date   = d.expense_date ? new Date(d.expense_date).toLocaleDateString() : '—';
        
        var editBtn    = (status==='pending'  && <?= $can_edit_expense    ? 'true':'false' ?>) ? `<button class="btn btn-sm btn-outline-secondary vk-btn-action" onclick="editGeneralExpense(${id})" title="${isSw?'Hariri':'Edit'}"><i class="bi bi-pencil-square"></i></button>` : '';
        var reviewBtn  = (status==='pending'  && <?= $can_review_expense  ? 'true':'false' ?>) ? `<button class="btn btn-sm btn-outline-primary vk-btn-action" onclick="reviewGeneralExpense(${id})" title="${isSw?'Pitia':'Mark Reviewed'}"><i class="bi bi-clipboard-check"></i></button>` : '';
        var approveBtn = (status==='reviewed' && <?= $can_approve_expense ? 'true':'false' ?>) ? `<button class="btn btn-sm btn-outline-success vk-btn-action" onclick="approveGeneralExpense(${id})" title="${isSw?'Idhinisha':'Approve'}"><i class="bi bi-check-circle-fill"></i></button>` : '';
        var paidBtn    = (status==='approved' && <?= $can_mark_paid       ? 'true':'false' ?>) ? `<button class="btn btn-sm btn-outline-primary vk-btn-action" onclick="markExpensePaid('general', ${id})" title="${isSw?'Thibitisha Malipo':'Mark as Paid'}"><i class="bi bi-cash-coin"></i></button>` : '';

        html += `<div class="vk-member-card">
            <div class="vk-card-header d-flex justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2" style="min-width:0;flex:1;overflow:hidden;">
                    <div class="vk-card-avatar flex-shrink-0" style="background:linear-gradient(135deg,#6610f2,#6f42c1);"><i class="bi bi-cash-stack"></i></div>
                    <div class="flex-grow-1" style="min-width:0;">
                        <div class="fw-bold text-dark lh-sm text-truncate" style="font-size:13px;">${vkEscape(d.description)}</div>
                        <small class="text-muted">${date}</small>
                    </div>
                </div>
                <span class="badge bg-${badge} rounded-pill px-2 flex-shrink-0" style="font-size:10px;">${status.toUpperCase()}</span>
            </div>
            <div class="vk-card-body">
                <div class="vk-card-row">
                    <span class="vk-card-label">${isSw ? 'Imegharimiwa' : 'Charged To'}</span>
                    <span class="vk-card-value">${renderChargedTo(d)}</span>
                </div>
                <div class="vk-card-row">
                    <span class="vk-card-label">${isSw ? 'Kiasi' : 'Amount'}</span>
                    <span class="vk-card-value fw-bold text-danger">Tsh ${amount}</span>
                </div>
                <div class="vk-card-row">
                    <span class="vk-card-label">${isSw ? 'Hali' : 'Status'}</span>
                    <span class="vk-card-value"><span class="badge bg-${badge}-subtle text-${badge} border border-${badge}-subtle rounded-pill px-2">${status}</span></span>
                </div>
            </div>
            <div class="vk-card-actions">
                <a href="<?= getUrl('general_expense_view') ?>?id=${id}" class="btn btn-sm btn-outline-primary vk-btn-action" title="${isSw?'Maelezo':'View'}"><i class="bi bi-eye-fill"></i></a>
                ${editBtn}${reviewBtn}${approveBtn}${paidBtn}
                <button class="btn btn-sm btn-outline-danger vk-btn-action" onclick="confirmDeleteGeneralExpense(${id})" title="${isSw ? 'Futa' : 'Delete'}">
                    <i class="bi bi-trash3-fill"></i>
                </button>
            </div>
        </div>`;
    });
    
    $wrapper.html(html);
}
</script>

<style>
.custom-stat-card { 
    background-color: #d1e7dd !important; 
    border-radius: 12px;
    transition: transform 0.2s;
}
.custom-stat-card:hover { transform: translateY(-5px); }
.custom-stat-card h4, .custom-stat-card p, .custom-stat-card i {
    color: #0c4128 !important;
}
.btn-white { background-color: white !important; color: #495057 !important; }
.btn-white:hover { background-color: #f8f9fa !important; }
.table thead th { background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; font-size: 11px; }
.dataTables_length label { 
    display: inline-flex !important; 
    align-items: center; 
    gap: 8px; 
    white-space: nowrap; 
    font-size: 0.85rem;
    color: #6c757d;
}
.dataTables_length select {
    border: 1px solid #dee2e6 !important;
    border-radius: 20px !important;
    padding: 2px 8px !important;
}
    @media (max-width: 768px) {
        .container-fluid { padding: 10px !important; }
        h3 { font-size: 1.4rem !important; }
        .btn-md-base { font-size: 0.85rem !important; padding: 8px 15px !important; }
        .card-header h6 { font-size: 0.9rem; }
        .table-responsive { display: none !important; }
        .table-responsive.d-print-block { display: none !important; }
        .vk-cards-wrapper { display: block !important; }
    }
    
    @media print {
        .table-responsive.d-print-block { display: block !important; }
        .vk-cards-wrapper { display: none !important; }
    }

    /* ═══ PRINT OPTIMIZATION (Standard System Logic) ═══ */
    @media print {
        /* @page margin handled by includes/print_footer_css.php */
        .no-print, .navbar, .header-wrapper, .sidebar-wrapper, .main-footer, .dataTables_paginate, .dataTables_length, .dataTables_filter, .dataTables_info { display: none !important; }
        body { background-color: white !important; margin: 0 !important; overflow: visible !important; }
        .container-fluid { padding: 0 !important; width: 100% !important; overflow: visible !important; }
        .card { border: none !important; box-shadow: none !important; }
        .table-responsive.d-print-block { display: block !important; overflow: visible !important; }
        .table { width: 100% !important; border-collapse: collapse !important; font-size: 10pt !important; }
        .table th, .table td { border: 1px solid #dee2e6 !important; padding: 6px !important; }
        .table .no-print, .table th:last-child, .table td:last-child { display: none !important; }
        .vk-cards-wrapper { display: none !important; }
        .print-header, .print-footer { display: block !important; }
    }

    /* Searchable filter dropdown (Select2) sized to match Bootstrap form-select */
    .vk-filter-select + .select2-container { width: 100% !important; }
    .select2-container--default .select2-selection--single {
        height: calc(2.5rem + 2px);
        border: 1px solid #dee2e6;
        border-radius: .375rem;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: calc(2.5rem); padding-left: .75rem;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 100%; }
    .select2-container--default.select2-container--focus .select2-selection--single,
    .select2-container--default.select2-container--open .select2-selection--single {
        border-color: #86b7fe; box-shadow: 0 0 0 .25rem rgba(13,110,253,.25);
    }
    .select2-dropdown { border-color: #86b7fe; }
    .select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #0d6efd; }
</style>

<?php include PRINT_FOOTER_CSS_FILE; include PRINT_FOOTER_FILE; ?>
<?php includeFooter(); ob_end_flush(); ?>
