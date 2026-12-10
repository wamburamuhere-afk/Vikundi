<?php
// app/constant/meetings/meeting_view.php — meeting details, attendance, documents.
ob_start();
require_once __DIR__ . '/../../../roots.php';
requireViewPermission('meetings');

$is_sw     = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$can_edit  = canEdit('meetings');
$t = function ($en, $sw) use ($is_sw) { return $is_sw ? $sw : $en; };

$id = intval($_GET['id'] ?? 0);
if (!$id) { redirectTo('meetings'); }

global $pdo;

$stmt = $pdo->prepare("SELECT m.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS creator_name
                       FROM meetings m LEFT JOIN users u ON m.created_by = u.user_id WHERE m.id = ?");
$stmt->execute([$id]);
$m = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$m) { redirectTo('meetings'); }

// Roster + current attendance for this meeting.
require_once __DIR__ . '/../../../includes/meeting_helpers.php';
$members = $pdo->prepare("
    SELECT c.customer_id,
           TRIM(CONCAT_WS(' ', c.first_name, c.middle_name, c.last_name)) AS name,
           COALESCE(a.status, 'absent') AS att_status
      FROM customers c
      LEFT JOIN meeting_attendance a ON a.member_id = c.customer_id AND a.meeting_id = :mid
     WHERE " . vk_meeting_roster_where('c') . "
     ORDER BY c.first_name, c.last_name
");
$members->execute(['mid' => $id]);
$roster = $members->fetchAll(PDO::FETCH_ASSOC);
$attendees = array_values(array_filter($roster, static fn($r) => $r['att_status'] === 'present'));

$att = vk_attendance_summary(array_map(fn($r) => ['status' => $r['att_status']], $roster));

// Default absence-fine amount (remembered from the last time fines were raised).
$dfStmt = $pdo->prepare("SELECT setting_value FROM group_settings WHERE setting_key = 'meeting_absence_fine'");
$dfStmt->execute();
$default_fine = (float) ($dfStmt->fetchColumn() ?: 0);

// Attached documents (reuses the #164 component; gated + access-filtered).
require_once __DIR__ . '/../../../includes/expense_attachments.php';
$__docs = vk_fetch_expense_attachments($pdo, 'meeting', $id);

$typeBadge   = ['agm' => 'danger', 'special' => 'warning', 'regular' => 'secondary'][$m['meeting_type']] ?? 'secondary';
$statusBadge = ['held' => 'success', 'cancelled' => 'danger', 'scheduled' => 'info'][$m['status']] ?? 'info';

includeHeader();
?>

<div class="container-fluid py-4" id="main-content" style="background:#f8f9fa;min-height:90vh;">
    <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
        <a href="<?= getUrl('meetings') ?>" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-arrow-left me-1"></i><?= $t('Back', 'Rudi') ?></a>
        <div class="d-flex align-items-center gap-2">
            <a href="<?= getUrl('meeting_print') ?>?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill"><i class="bi bi-printer me-1"></i><?= $t('Print', 'Chapisha') ?></a>
            <?php if ($can_edit): ?>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="btnReminder"><i class="bi bi-chat-dots me-1"></i><?= $t('Send SMS Reminder', 'Tuma Ukumbusho wa SMS') ?></button>
            <?php endif; ?>
            <span class="badge bg-<?= $statusBadge ?> px-3 py-2"><?= ucfirst($m['status']) ?></span>
        </div>
    </div>

    <div class="row g-3">
        <!-- Details -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold text-primary"><i class="bi bi-people-fill me-2"></i><?= safe_output($m['title']) ?></h5>
                    <span class="badge bg-<?= $typeBadge ?>-subtle text-<?= $typeBadge ?> border border-<?= $typeBadge ?>-subtle text-uppercase mt-1"><?= $m['meeting_type'] ?></span>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr><td class="text-muted small fw-semibold" style="width:35%"><?= $t('Date', 'Tarehe') ?></td><td><?= date('d M Y', strtotime($m['meeting_date'])) ?><?= $m['meeting_time'] ? ' &middot; ' . date('h:i A', strtotime($m['meeting_time'])) : '' ?></td></tr>
                        <tr><td class="text-muted small fw-semibold"><?= $t('Location', 'Mahali') ?></td><td><?= $m['location'] ? safe_output($m['location']) : '<span class="text-muted">—</span>' ?></td></tr>
                        <tr><td class="text-muted small fw-semibold"><?= $t('Recorded by', 'Imeandikwa na') ?></td><td><?= safe_output($m['creator_name'] ?: '—') ?></td></tr>
                    </table>
                    <?php if ($m['agenda']): ?>
                        <h6 class="fw-bold mt-3 mb-1 small text-uppercase text-muted"><?= $t('Agenda', 'Ajenda') ?></h6>
                        <div class="border rounded p-2 bg-light small" style="white-space:pre-wrap;"><?= safe_output($m['agenda']) ?></div>
                    <?php endif; ?>
                    <?php if ($m['minutes']): ?>
                        <h6 class="fw-bold mt-3 mb-1 small text-uppercase text-muted"><?= $t('Minutes', 'Muhtasari') ?></h6>
                        <div class="border rounded p-2 bg-light small" style="white-space:pre-wrap;"><?= safe_output($m['minutes']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Who attended: only the ticked members, numbered A–Z (UKUU, 2026-12: the ticks
             were lost among 400+ names). Rebuilt in the browser after Save. -->
        <div class="col-lg-7 order-lg-3">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-success"><i class="bi bi-person-check-fill me-2"></i><?= $t('Attended', 'Waliohudhuria') ?> (<span id="attendeesCount"><?= count($attendees) ?></span>)</h6>
                </div>
                <div class="card-body">
                    <ol id="attendeesList" class="mb-0 small" style="columns:2;column-gap:28px;">
                        <?php foreach ($attendees as $r): ?>
                        <li><?= safe_output($r['name'] !== '' ? $r['name'] : ('Member #' . (int) $r['customer_id'])) ?></li>
                        <?php endforeach; ?>
                    </ol>
                    <div id="attendeesEmpty" class="text-muted small<?= $attendees ? ' d-none' : '' ?>"><?= $t('No attendance saved yet. Tick the members who attended and press Save Attendance.', 'Bado hakuna mahudhurio. Weka alama kwa waliohudhuria kisha bonyeza Hifadhi Mahudhurio.') ?></div>
                </div>
            </div>
        </div>

        <!-- Attendance -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-check2-square me-2"></i><?= $t('Attendance', 'Mahudhurio') ?></h6>
                    <span class="badge bg-success-subtle text-success border border-success-subtle" id="attCount"><?= $att['present'] ?>/<?= $att['total'] ?></span>
                </div>
                <div class="card-body">
                    <form id="attendanceForm">
                        <input type="hidden" name="meeting_id" value="<?= $id ?>">
                        <?php if (!empty($roster)): ?>
                        <!-- Search: hides the names that don't match; ticks are kept and Save still saves everyone. -->
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" id="attSearch" class="form-control" autocomplete="off" placeholder="<?= $t('Search name...', 'Tafuta jina...') ?>">
                        </div>
                        <div class="btn-group btn-group-sm w-100 mb-2" role="group" id="attFilter">
                            <button type="button" class="btn btn-outline-secondary active" data-show="all"><?= $t('All', 'Wote') ?></button>
                            <button type="button" class="btn btn-outline-success" data-show="present"><?= $t('Attended', 'Waliohudhuria') ?></button>
                            <button type="button" class="btn btn-outline-danger" data-show="absent"><?= $t('Absent', 'Hawakuhudhuria') ?></button>
                        </div>
                        <?php endif; ?>
                        <div style="max-height:340px;overflow-y:auto;">
                            <?php foreach ($roster as $r): $mid = (int) $r['customer_id']; $present = $r['att_status'] === 'present'; ?>
                            <div class="form-check d-flex align-items-center justify-content-between border-bottom py-2 att-row" data-name="<?= htmlspecialchars(mb_strtolower($r['name'] !== '' ? $r['name'] : ('Member #' . $mid))) ?>">
                                <label class="form-check-label small" for="att<?= $mid ?>"><?= safe_output($r['name'] !== '' ? $r['name'] : ('Member #' . $mid)) ?></label>
                                <input class="form-check-input att-box" type="checkbox" id="att<?= $mid ?>" name="present[]" value="<?= $mid ?>" <?= $present ? 'checked' : '' ?> <?= $can_edit ? '' : 'disabled' ?>>
                            </div>
                            <?php endforeach; ?>
                            <?php if (empty($roster)): ?><div class="text-muted small text-center py-3"><?= $t('No members yet.', 'Hakuna wanachama bado.') ?></div><?php endif; ?>
                            <div id="attNoMatch" class="text-muted small text-center py-3 d-none"><?= $t('No name matches the search.', 'Hakuna jina linalolingana.') ?></div>
                        </div>
                        <?php if ($can_edit && !empty($roster)): ?>
                        <button type="submit" class="btn btn-primary btn-sm w-100 mt-3 rounded-pill"><i class="bi bi-save me-1"></i><?= $t('Save Attendance', 'Hifadhi Mahudhurio') ?></button>
                        <?php endif; ?>
                    </form>
                    <?php if ($can_edit && !empty($roster)): ?>
                    <button type="button" id="btnFine" class="btn btn-outline-danger btn-sm w-100 mt-2 rounded-pill">
                        <i class="bi bi-cash-coin me-1"></i><?= $t('Fine Absentees', 'Tozwa Faini Waliokosa') ?> (<span id="absentCount"><?= $att['absent'] ?></span>)
                    </button>
                    <small class="text-muted d-block mt-1"><?= $t('Fines the members currently saved as absent. Save attendance first.', 'Hutoza waliohifadhiwa kama hawakuhudhuria. Hifadhi mahudhurio kwanza.') ?></small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php echo vk_render_attachments_section($__docs, true, $is_sw); ?>
</div>

<script>
const isSw = <?= $is_sw ? 'true' : 'false' ?>;
const MEETING_ID = <?= (int) $id ?>;
const DEFAULT_FINE = <?= json_encode((float) $default_fine) ?>;

$('#btnReminder').on('click', function(){
    Swal.fire({ title:isSw?'Tuma ukumbusho?':'Send reminder?', text:isSw?'SMS itatumwa kwa wanachama wote wenye namba ya simu.':'An SMS will be sent to every member with a phone number.', icon:'question', showCancelButton:true, confirmButtonText:isSw?'Ndio, Tuma':'Yes, send' })
    .then(r=>{ if(!r.isConfirmed) return;
        Swal.fire({ title:isSw?'Inatuma...':'Sending...', didOpen:()=>Swal.showLoading(), allowOutsideClick:false });
        $.post('/actions/send_meeting_reminder', { meeting_id: MEETING_ID }, res=>{
            if(res.success) Swal.fire({ icon:'success', title:isSw?'Imetumwa':'Sent', text:res.message });
            else Swal.fire('Error', res.message||'Error', 'error');
        }, 'json').fail(()=>Swal.fire('Error','Server error','error'));
    });
});

$('#btnFine').on('click', function(){
    Swal.fire({ title:isSw?'Tozwa faini waliokosa':'Fine absentees', input:'number',
        inputLabel:isSw?'Kiasi cha faini (TZS)':'Fine amount (TZS)',
        inputValue: DEFAULT_FINE>0 ? DEFAULT_FINE : '',
        showCancelButton:true, confirmButtonText:isSw?'Tozwa':'Create fines', confirmButtonColor:'#dc3545',
        inputValidator:v=>(!v||parseFloat(v)<=0)?(isSw?'Weka kiasi sahihi':'Enter a valid amount'):undefined
    }).then(r=>{ if(!r.isConfirmed) return;
        $.post('/actions/generate_absence_fines', { meeting_id: MEETING_ID, amount: r.value }, res=>{
            if(res.success) Swal.fire({ icon:'success', title:isSw?'Imefanyika':'Done', text:res.message });
            else Swal.fire('Error', res.message||'Error', 'error');
        }, 'json').fail(()=>Swal.fire('Error','Server error','error'));
    });
});

$('.att-box').on('change', function(){
    const total = $('.att-box').length, present = $('.att-box:checked').length;
    $('#attCount').text(present + '/' + total);
});
// Search the attendance list by name (any part of the name, any case).
// and/or show only those ticked (Attended) or not ticked (Absent).
let attShow = 'all';
function applyAttFilter(){
    const q = $('#attSearch').val().trim().toLowerCase();
    let shown = 0;
    $('.att-row').each(function(){
        const ticked = $(this).find('.att-box').is(':checked');
        const hit = (q === '' || String($(this).data('name')).includes(q))
                 && (attShow === 'all' || (attShow === 'present') === ticked);
        $(this).toggleClass('d-none', !hit).toggleClass('d-flex', hit);
        if (hit) shown++;
    });
    $('#attNoMatch').toggleClass('d-none', shown > 0);
}
$('#attSearch').on('input', applyAttFilter);
$('#attFilter').on('click', 'button', function(){
    $('#attFilter button').removeClass('active'); $(this).addClass('active');
    attShow = $(this).data('show');
    applyAttFilter();
});
// The "Attended" list, from the saved ticks, numbered A–Z (the roster is already A–Z).
function rebuildAttendees(){
    const $ol = $('#attendeesList').empty();
    $('.att-row').each(function(){
        if ($(this).find('.att-box').is(':checked')) {
            $('<li>').text($.trim($(this).find('label').text())).appendTo($ol);
        }
    });
    const n = $ol.children().length;
    $('#attendeesCount').text(n);
    $('#attendeesEmpty').toggleClass('d-none', n > 0);
}
$('#attendanceForm').on('submit', function(e){
    e.preventDefault();
    const $btn = $(this).find('button[type=submit]'); const old = $btn.html();
    $btn.prop('disabled',true).html('<span class="spinner-border spinner-border-sm"></span>');
    $.ajax({ url:'/actions/save_meeting_attendance', type:'POST', data:$(this).serialize(),
        success:res=>{
            if(res.success){
                // Show how many attended (the ticked ones) out of everyone on the list.
                const present = Number(res.present || 0), total = Number(res.total || 0);
                $('#attCount').text(present + '/' + total);
                $('#absentCount').text(total - present);
                rebuildAttendees();
                Swal.fire({icon:'success', title:isSw?'Mahudhurio yamehifadhiwa':'Attendance saved',
                    html: isSw ? `Waliohudhuria: <b>${present}</b> kati ya <b>${total}</b><br><span class="text-muted small">Hawakuhudhuria: ${total - present}</span>`
                               : `Attended: <b>${present}</b> of <b>${total}</b><br><span class="text-muted small">Absent: ${total - present}</span>`});
            } else Swal.fire('Error',res.message||'Error','error');
            $btn.prop('disabled',false).html(old);
        },
        error:()=>{ Swal.fire('Error','Server error','error'); $btn.prop('disabled',false).html(old); }, dataType:'json' });
});
</script>

<?php includeFooter(); ob_end_flush(); ?>
