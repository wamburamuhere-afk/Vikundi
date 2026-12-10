<?php
ob_start();
require_once __DIR__ . '/../../../roots.php';
requireViewPermission('expenses');

$is_sw       = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$can_review  = canReview('expenses');
$can_approve = canApprove('expenses');

$id = intval($_GET['id'] ?? 0);
if (!$id) { redirectTo('accounts/other_expenses'); }

global $pdo;

$stmt = $pdo->prepare("
    SELECT ge.*,
           TRIM(CONCAT_WS(' ', uc.first_name, uc.middle_name, uc.last_name)) AS creator_name,
           uc.username AS creator_username, rc.role_name AS creator_role,
           TRIM(CONCAT_WS(' ', ur.first_name, ur.middle_name, ur.last_name)) AS reviewer_name,
           rr.role_name AS reviewer_role,
           TRIM(CONCAT_WS(' ', ua.first_name, ua.middle_name, ua.last_name)) AS approver_name,
           ra.role_name AS approver_role,
           TRIM(CONCAT_WS(' ', c.first_name, c.middle_name, c.last_name)) AS member_name,
           gc.name AS gec_category, gs.name AS gec_subcategory
      FROM general_expenses ge
      LEFT JOIN customers c ON ge.member_id = c.customer_id
      LEFT JOIN general_expense_categories gc ON gc.id = ge.category_id
      LEFT JOIN general_expense_categories gs ON gs.id = ge.subcategory_id
      LEFT JOIN users uc ON ge.created_by  = uc.user_id
      LEFT JOIN roles rc ON uc.role_id     = rc.role_id
      LEFT JOIN users ur ON ge.reviewed_by = ur.user_id
      LEFT JOIN roles rr ON ur.role_id     = rr.role_id
      LEFT JOIN users ua ON ge.approved_by = ua.user_id
      LEFT JOIN roles ra ON ua.role_id     = ra.role_id
     WHERE ge.id = ?
");
$stmt->execute([$id]);
$ge = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$ge) { redirectTo('accounts/other_expenses'); }

$settings = $pdo->query("SELECT setting_key, setting_value FROM group_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$currency = $settings['currency'] ?? 'TZS';

// Members this expense is charged to (Makato): category "charged to members".
require_once __DIR__ . '/../../../includes/expense_categories.php';
$charged = [];
try {
    $cm = $pdo->prepare("SELECT gm.member_id, gm.amount, TRIM(CONCAT_WS(' ', c.first_name, c.middle_name, c.last_name)) AS name
                           FROM general_expense_members gm LEFT JOIN customers c ON c.customer_id = gm.member_id
                          WHERE gm.expense_id = ? ORDER BY c.first_name, c.last_name");
    $cm->execute([$id]);
    $charged = $cm->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $charged = [];
}
$gec_label = vk_gec_label($ge['gec_category'] ?? null, $ge['gec_subcategory'] ?? null);

$status    = $ge['status'] ?? 'pending';
$badge_map = ['pending'=>'warning','reviewed'=>'info','approved'=>'success','rejected'=>'danger'];
$badge     = $badge_map[$status] ?? 'secondary';

$creator_name  = trim($ge['creator_name'])  ?: ($ge['creator_username'] ?? '—');
$reviewer_name = trim($ge['reviewer_name']) ?: '';
$approver_name = trim($ge['approver_name']) ?: '';

$wf = [
    'created_by_name'  => $creator_name,
    'created_by_role'  => $ge['creator_role']  ?? '',
    'created_at'       => $ge['created_at']    ?? '',
    'reviewed_by_name' => $reviewer_name,
    'reviewed_by_role' => $ge['reviewer_role'] ?? '',
    'reviewed_at'      => $ge['reviewed_at']   ?? '',
    'approved_by_name' => $approver_name,
    'approved_by_role' => $ge['approver_role'] ?? '',
    'approved_at'      => $ge['approved_at']   ?? '',
];

includeHeader();
?>

<div class="container-fluid mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0 fw-bold">
                <?= $is_sw ? 'Maelezo ya Matumizi' : 'Expense Details' ?>
                <span class="badge bg-<?= $badge ?> ms-2"><?= ucfirst($status) ?></span>
            </h4>
            <p class="text-muted small mb-0">GE #<?= $ge['id'] ?></p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= getUrl('accounts/other_expenses') ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i><?= $is_sw ? 'Rudi' : 'Back' ?>
            </a>
            <?php if ($status === 'pending' && $can_review): ?>
            <button class="btn btn-primary btn-sm" onclick="reviewGE(<?= $id ?>)">
                <i class="bi bi-clipboard-check me-1"></i><?= $is_sw ? 'Pitia' : 'Mark Reviewed' ?>
            </button>
            <?php endif; ?>
            <?php if ($status === 'reviewed' && $can_approve): ?>
            <button class="btn btn-success btn-sm" onclick="approveGE(<?= $id ?>)">
                <i class="bi bi-check2-circle me-1"></i><?= $is_sw ? 'Idhinisha' : 'Approve' ?>
            </button>
            <?php endif; ?>
            <a href="<?= getUrl('print_general_expense') ?>?id=<?= $id ?>" target="_blank" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-printer me-1"></i><?= $is_sw ? 'Chapa' : 'Print' ?>
            </a>
        </div>
    </div>

    <?php require WORKFLOW_AUDIT_PANEL_FILE; ?>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-2 fw-bold text-warning border-0">
                    <i class="bi bi-receipt me-1"></i><?= $is_sw ? 'Maelezo ya Gharama' : 'Expense Details' ?>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <td class="text-muted small fw-semibold" style="width:42%"><?= $is_sw?'Maelezo':'Description' ?></td>
                            <td class="fw-bold"><?= safe_output($ge['description']) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Kiasi':'Amount' ?></td>
                            <td class="fw-bold text-danger"><?= $currency ?> <?= number_format($ge['amount'], 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Tarehe':'Date' ?></td>
                            <td><?= date('d M Y', strtotime($ge['expense_date'])) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Imegharimiwa':'Charged To' ?></td>
                            <td>
                                <?php if ($charged): ?>
                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2"><i class="bi bi-people-fill me-1"></i><?= count($charged) ?> <?= $is_sw ? 'wanachama' : 'members' ?> × <?= number_format((float) $charged[0]['amount'], 2) ?></span>
                                    <div class="small text-muted mt-1"><?= $is_sw ? 'Kila mmoja anakatwa kwenye salio lake baada ya kuidhinishwa.' : 'Each is charged from their balance once approved.' ?></div>
                                <?php elseif (!empty($ge['member_id']) && trim((string)($ge['member_name'] ?? '')) !== ''): ?>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2"><i class="bi bi-person-fill me-1"></i><?= safe_output($ge['member_name']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted"><i class="bi bi-people me-1"></i><?= $is_sw?'Kikundi (Jumla)':'Whole organization' ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($gec_label !== ''): ?>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Aina ya Matumizi':'Category' ?></td>
                            <td><?= safe_output($gec_label) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!empty($ge['category'])): ?>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Kategoria':'Category' ?></td>
                            <td><?= safe_output($ge['category']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td class="text-muted small fw-semibold"><?= $is_sw?'Hali':'Status' ?></td>
                            <td><span class="badge bg-<?= $badge ?>"><?= ucfirst($status) ?></span></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-2 fw-bold text-primary border-0">
                    <i class="bi bi-diagram-3 me-1"></i><?= $is_sw?'Hali ya Idhini':'Approval Progress' ?>
                </div>
                <div class="card-body">
                    <?php
                    $steps = [
                        ['pending',  'bi-pencil-square',  'warning', $is_sw?'Imeundwa':'Created',     $creator_name,  $ge['creator_role']??'',  $ge['created_at']??''],
                        ['reviewed', 'bi-clipboard-check','info',    $is_sw?'Imepitwa':'Reviewed',     $reviewer_name, $ge['reviewer_role']??'', $ge['reviewed_at']??''],
                        ['approved', 'bi-check2-all',     'success', $is_sw?'Imeidhinishwa':'Approved',$approver_name, $ge['approver_role']??'', $ge['approved_at']??''],
                    ];
                    foreach ($steps as [$s, $icon, $color, $label, $person, $role, $dt]):
                    ?>
                    <div class="d-flex align-items-start mb-3">
                        <div class="me-3 mt-1">
                            <span class="badge rounded-circle p-2 bg-<?= !empty($person)?$color:'light text-muted' ?>" style="width:28px;height:28px;display:flex;align-items:center;justify-content:center;">
                                <i class="bi <?= $icon ?> small"></i>
                            </span>
                        </div>
                        <div>
                            <div class="fw-semibold small text-<?= !empty($person)?$color:'muted' ?>"><?= $label ?></div>
                            <?php if (!empty($person)): ?>
                                <div class="small"><?= htmlspecialchars($person) ?><?= $role ? ' &mdash; <span class="text-muted">'.htmlspecialchars($role).'</span>':'' ?></div>
                                <?php if ($dt): ?><div style="font-size:.72rem;" class="text-muted"><?= date('d M Y, h:i A', strtotime($dt)) ?></div><?php endif; ?>
                            <?php else: ?>
                                <div class="small text-muted fst-italic"><?= $is_sw?'Inasubiri...':'Pending...' ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($charged): ?>
    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white py-2 fw-bold text-primary border-0 d-flex justify-content-between">
            <span><i class="bi bi-people-fill me-1"></i><?= $is_sw ? 'Wanachama wanaokatwa' : 'Members charged' ?> (<?= count($charged) ?>)</span>
            <span><?= $currency ?> <?= number_format(array_sum(array_map(static fn($r) => (float) $r['amount'], $charged)), 2) ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                <table class="table table-sm table-striped mb-0">
                    <thead class="table-light"><tr><th style="width:60px">#</th><th><?= $is_sw ? 'Jina' : 'Name' ?></th><th class="text-end"><?= $is_sw ? 'Kiasi' : 'Amount' ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($charged as $i => $cm): ?>
                        <tr><td><?= $i + 1 ?></td><td><?= safe_output($cm['name'] !== '' && $cm['name'] !== null ? $cm['name'] : ('#' . $cm['member_id'])) ?></td><td class="text-end"><?= number_format((float) $cm['amount'], 2) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php
        // Attached documents (detail view only). Reusable component — pass true
        // to $show here; the print page keeps them off.
        require_once __DIR__ . '/../../../includes/expense_attachments.php';
        $__ge_docs = vk_fetch_expense_attachments($pdo, 'general_expense', (int) $ge['id']);
        echo vk_render_attachments_section($__ge_docs, true, $is_sw);
    ?>
</div>

<script>
function _gePost(url, id, msg) {
    Swal.fire({ title: msg, didOpen: () => Swal.showLoading() });
    $.post(url, { id: id }, function(r) {
        if (r.success) {
            Swal.fire({ icon:'success', title:'Done', text:r.message, timer:1500, showConfirmButton:false }).then(() => location.reload());
        } else { Swal.fire('Error', r.message, 'error'); }
    }, 'json').fail(() => Swal.fire('Error', 'Server error', 'error'));
}
function reviewGE(id) {
    Swal.fire({ title:'<?= $is_sw?"Pitia gharama hii?":"Mark as Reviewed?" ?>', icon:'question', showCancelButton:true,
        confirmButtonText:'<?= $is_sw?"Ndio":"Yes, Reviewed" ?>'
    }).then(r => { if (r.isConfirmed) _gePost('<?= getUrl('api/review_general_expense') ?>', id, '<?= $is_sw?"Inatuma...":"Submitting..." ?>'); });
}
function approveGE(id) {
    Swal.fire({ title:'<?= $is_sw?"Idhinisha gharama hii?":"Approve this expense?" ?>',
        text: '<?= $is_sw?"Salio la kikundi litapunguzwa.":"Group balance will be deducted." ?>',
        icon:'question', showCancelButton:true,
        confirmButtonText:'<?= $is_sw?"Ndio, Idhinisha":"Yes, Approve" ?>', confirmButtonColor:'#198754'
    }).then(r => { if (r.isConfirmed) _gePost('<?= getUrl('api/approve_general_expense') ?>', id, '<?= $is_sw?"Inaidhinisha...":"Approving..." ?>'); });
}
</script>

<?php includeFooter(); ?>
