<?php
/**
 * SMS Settings for a group on the shared server (included by sms_settings.php when
 * vk_sms_platform() is set): SMS goes through BJP's NextSMS account, so there is no
 * gateway to configure. SMS are prepaid: this page is the group's SMS dashboard —
 * what it bought, sent and has left, every purchase, and SMS sent month by month —
 * with the approved Sender ID, the contribution reminders, and a Sender ID request.
 *
 * Expects $plat (vk_sms_platform()), $pdo, $is_sw.
 */
$bal       = vk_sms_balance($pdo, $plat);
$purchases = vk_sms_purchases($pdo, 100);
$spent     = array_sum(array_map(static fn($p) => (float) $p['amount'], $purchases));
$trend     = vk_sms_monthly_sent($pdo, 12);
$token     = (string) (vk_sms_account()['token'] ?? '') !== '';
$ready     = vk_sms_check($plat, $token, $bal['left'], 0, $is_sw);
$low       = vk_sms_low($bal['left'], $bal['bought']);
$t         = static fn(string $en, string $sw): string => $is_sw ? $sw : $en;
$money     = static fn(float $n): string => 'TSh ' . number_format($n, 0);
$canAsk    = $plat['status'] !== 'requested';
$months    = $is_sw ? [1 => 'Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ago', 'Sep', 'Okt', 'Nov', 'Des'] : [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$trendLbl  = array_map(static fn($ym) => $months[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 2, 2), array_keys($trend));
$bought12  = array_fill_keys(array_keys($trend), 0);
foreach ($purchases as $p) {
    $ym = substr((string) $p['bought_on'], 0, 7);
    if (isset($bought12[$ym])) {
        $bought12[$ym] += (int) $p['sms'];
    }
}

// Contribution reminders (includes/sms_reminders.php): switched on in Group Settings.
require_once __DIR__ . '/../../../includes/sms_reminders.php';
$gs      = $pdo->query("SELECT setting_key, setting_value FROM group_settings WHERE setting_key IN ('sms_reminders_enabled', 'sms_reminder_last_run', 'late_fine_day')")->fetchAll(PDO::FETCH_KEY_PAIR);
$remOn   = vk_rem_enabled($gs);
$remNext = vk_rem_next_date(new DateTimeImmutable('today'), (int) late_settings($gs)['fine_day']);
$remLast = json_decode((string) ($gs['sms_reminder_last_run'] ?? ''), true);

require_once __DIR__ . '/../../../header.php';
?>
<div class="container py-4" style="max-width: 960px;">
    <h2 class="mb-1"><i class="bi bi-phone-vibrate text-primary"></i> <?= $t('SMS', 'SMS') ?></h2>
    <p class="text-muted"><?= $t('SMS for your group is provided by BJP Technologies, prepaid. Your messages show your group\'s own Sender ID.',
                                 'SMS za kikundi chenu zinatolewa na BJP Technologies, kwa kulipia kabla. Ujumbe wenu unaonyesha Sender ID ya kikundi chenu.') ?></p>

    <?php if ($bal['bought'] > 0 && $bal['left'] === 0): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-octagon me-1"></i><strong><?= $t('No SMS left.', 'SMS zimeisha.') ?></strong>
            <?= $t('Nothing can be sent, reminders included, until the group buys more from BJP Technologies.',
                   'Hakuna kinachoweza kutumwa, pamoja na kumbukumbu, hadi kikundi kinunue SMS zaidi kutoka BJP Technologies.') ?></div>
    <?php elseif ($bal['bought'] > 0 && $low): ?>
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i><?= $t('Only', 'Zimebaki') ?> <strong><?= number_format($bal['left']) ?></strong>
            <?= $t('SMS left. Buy more from BJP Technologies before they run out.', 'SMS tu. Nunueni zaidi kutoka BJP Technologies kabla hazijaisha.') ?></div>
    <?php elseif ($bal['bought'] === 0): ?>
        <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i><?= $t('The group has no SMS yet. Buy a bundle from BJP Technologies (TSh', 'Kikundi bado hakina SMS. Nunueni kifurushi kutoka BJP Technologies (TSh') ?>
            <?= number_format((float) $plat['price']) ?> <?= $t('per SMS).', 'kwa SMS).') ?></div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('Bought', 'Zilizonunuliwa') ?></div>
                <div class="fs-3 fw-bold text-primary"><?= number_format($bal['bought']) ?></div>
                <div class="small text-muted"><?= $money($spent) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('Sent', 'Zilizotumwa') ?></div>
                <div class="fs-3 fw-bold"><?= number_format($bal['sent']) ?></div>
                <div class="small text-muted"><?= $money($bal['sent'] * (float) $plat['price']) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('Left', 'Zilizobaki') ?></div>
                <div class="fs-3 fw-bold <?= $bal['left'] === 0 ? 'text-danger' : ($low ? 'text-warning' : 'text-success') ?>"><?= number_format($bal['left']) ?></div>
                <?php $pct = $bal['bought'] > 0 ? (int) round($bal['left'] * 100 / $bal['bought']) : 0; ?>
                <div class="progress mt-1" style="height:6px"><div class="progress-bar <?= $bal['left'] === 0 ? 'bg-danger' : ($low ? 'bg-warning' : 'bg-success') ?>" style="width: <?= $pct ?>%"></div></div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('Sender ID', 'Sender ID') ?></div>
                <?php if ($plat['sender_id'] !== ''): ?>
                    <div class="fs-5 fw-bold text-break"><?= safe_output($plat['sender_id']) ?></div>
                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i><?= $t('Approved', 'Imeidhinishwa') ?></span>
                <?php else: ?>
                    <div class="fs-6 text-muted"><?= $t('None yet', 'Bado hakuna') ?></div>
                <?php endif; ?>
            </div></div>
        </div>
    </div>
    <?php if (!$ready['ok']): ?>
        <div class="small text-danger mb-3"><i class="bi bi-exclamation-circle me-1"></i><?= safe_output($ready['reason']) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold"><i class="bi bi-bar-chart me-2 text-primary"></i><?= $t('The last 12 months', 'Miezi 12 iliyopita') ?></h6></div>
        <div class="card-body">
            <div style="position: relative; height: 240px;"><canvas id="smsTrend" aria-label="<?= $t('SMS bought and sent per month', 'SMS zilizonunuliwa na kutumwa kwa mwezi') ?>"></canvas></div>
            <div class="small text-muted mt-2"><?= $t('A long message counts as 2 or more SMS (160 characters each; 70 with emoji).',
                                                      'Ujumbe mrefu unahesabiwa SMS 2 au zaidi (herufi 160 kila moja; 70 ukiwa na emoji).') ?></div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold"><i class="bi bi-receipt me-2 text-primary"></i><?= $t('SMS purchases', 'Manunuzi ya SMS') ?></h6></div>
        <div class="card-body p-0">
            <?php if (!$purchases): ?>
                <p class="text-muted small p-3 mb-0"><?= $t('No purchases yet.', 'Bado hakuna manunuzi.') ?></p>
            <?php else: ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr>
                    <th class="ps-3"><?= $t('Date', 'Tarehe') ?></th><th class="text-end">SMS</th><th class="text-end"><?= $t('Amount', 'Kiasi') ?></th>
                    <th><?= $t('Reference', 'Kumbukumbu') ?></th><th class="pe-3"><?= $t('Note', 'Maelezo') ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($purchases as $p): $rev = (int) $p['sms'] < 0; ?>
                    <tr class="<?= $rev ? 'text-danger' : '' ?>">
                        <td class="ps-3 text-nowrap"><?= date('j M Y', strtotime((string) $p['bought_on'])) ?></td>
                        <td class="text-end fw-semibold"><?= ($rev ? '' : '+') . number_format((int) $p['sms']) ?></td>
                        <td class="text-end text-nowrap"><?= $money((float) $p['amount']) ?></td>
                        <td><?= safe_output((string) $p['reference']) ?></td>
                        <td class="pe-3 small"><?= $rev ? '<span class="badge bg-danger-subtle text-danger me-1">' . $t('Correction', 'Marekebisho') . '</span>' : '' ?><?= safe_output((string) $p['note']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="bi bi-alarm me-2 text-primary"></i><?= $t('Contribution reminders', 'Kumbukumbu za michango') ?></h6>
            <span class="badge <?= $remOn ? 'bg-success' : 'bg-secondary' ?>"><?= $remOn ? $t('On', 'Imewashwa') : $t('Off', 'Imezimwa') ?></span>
        </div>
        <div class="card-body small">
            <p class="mb-2 text-muted"><?= $t('3 days before the pay-by day, members who are behind get one SMS with the amount they owe.',
                                              'Siku 3 kabla ya siku ya mwisho wa kulipa, wanachama wanaodaiwa wanapata SMS moja yenye kiasi wanachodaiwa.') ?></p>
            <?php if ($remOn): ?>
                <div><?= $t('Next reminder:', 'Kumbukumbu inayofuata:') ?> <strong><?= date('j M Y', strtotime($remNext)) ?></strong>, 09:00</div>
            <?php endif; ?>
            <?php if (is_array($remLast)): ?>
                <div class="mt-1"><?= $t('Last reminder', 'Kumbukumbu ya mwisho') ?> (<?= safe_output((string) $remLast['at']) ?>):
                    <?php if (($remLast['status'] ?? '') === 'blocked'): ?>
                        <span class="text-danger"><?= $t('not sent', 'haikutumwa') ?> — <?= safe_output((string) $remLast['reason']) ?></span>
                    <?php else: ?>
                        <strong><?= (int) $remLast['sent'] ?></strong> <?= $t('sent', 'zimetumwa') ?>
                        <?php if ((int) $remLast['failed'] > 0): ?> · <span class="text-danger"><?= (int) $remLast['failed'] ?> <?= $t('failed', 'zimeshindwa') ?></span><?php endif; ?>
                        <?php if ((int) $remLast['skipped'] > 0): ?> · <span class="text-warning"><?= (int) $remLast['skipped'] ?> <?= $t('skipped (SMS ran out)', 'zimerukwa (SMS ziliisha)') ?></span><?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <a href="<?= getUrl('group_settings') ?>" class="d-inline-block mt-2"><?= $remOn ? $t('Change in Group Settings', 'Badilisha kwenye Mipangilio ya Kikundi') : $t('Turn on in Group Settings → Late Payment Rules', 'Washa kwenye Mipangilio ya Kikundi → Sheria za Kuchelewa Kulipa') ?></a>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold"><i class="bi bi-person-badge me-2 text-primary"></i><?= $t('Request a Sender ID', 'Omba Sender ID') ?></h6></div>
        <div class="card-body">
            <?php if ($plat['status'] === 'requested'): ?>
                <div class="alert alert-info mb-0">
                    <i class="bi bi-hourglass-split me-1"></i>
                    <?= $t('Your request for', 'Ombi lenu la') ?> <strong><?= safe_output($plat['requested_name']) ?></strong>
                    <?= $t('is waiting for BJP Technologies.', 'linasubiri BJP Technologies.') ?>
                </div>
            <?php else: ?>
                <?php if ($plat['status'] === 'rejected'): ?>
                    <div class="alert alert-warning">
                        <?= $t('Your request for', 'Ombi lenu la') ?> <strong><?= safe_output($plat['requested_name']) ?></strong> <?= $t('was not approved.', 'halikuidhinishwa.') ?>
                        <?php if ($plat['decision_note'] !== ''): ?><br><span class="small"><?= safe_output($plat['decision_note']) ?></span><?php endif; ?>
                    </div>
                <?php endif; ?>
                <p class="small text-muted"><?= $plat['sender_id'] !== ''
                    ? $t('To change your Sender ID, request a new one. The current one keeps working until the new one is approved.',
                         'Kubadilisha Sender ID, ombeni mpya. Iliyopo itaendelea kufanya kazi hadi mpya iidhinishwe.')
                    : $t('The name members see as the sender, e.g. your group\'s short name. 3 to 11 letters or digits.',
                         'Jina wanachama wataona kama mtumaji, mfano jina fupi la kikundi. Herufi au namba 3 hadi 11.') ?></p>
                <form id="senderForm" class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold" for="sender_name"><?= $t('Sender ID wanted', 'Sender ID mnayotaka') ?></label>
                        <input class="form-control text-uppercase" id="sender_name" name="sender_name" maxlength="11" required pattern="[A-Za-z0-9][A-Za-z0-9 .\-]{1,9}[A-Za-z0-9]">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold" for="reason"><?= $t('Note (optional)', 'Maelezo (si lazima)') ?></label>
                        <input class="form-control" id="reason" name="reason" maxlength="300">
                    </div>
                    <div class="col-12"><button class="btn btn-primary px-4" id="btnRequest"><i class="bi bi-send me-1"></i><?= $t('Send request', 'Tuma ombi') ?></button></div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
        <?php if ($ready['ok']): ?>
        <button type="button" class="btn btn-outline-primary px-4" id="btnTest"><i class="bi bi-send me-1"></i><?= $t('Send Test SMS', 'Tuma SMS ya Jaribio') ?></button>
        <?php endif; ?>
        <a href="<?= getUrl('sms_center') ?>" class="btn btn-outline-secondary px-4 ms-auto"><i class="bi bi-arrow-left me-1"></i><?= $t('Back to SMS Center', 'Rudi Kituo cha SMS') ?></a>
    </div>
</div>

<?php include("footer.php"); ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const el = document.getElementById('smsTrend');
    if (el && window.Chart) {
        new Chart(el, {
            type: 'bar',
            data: {
                labels: <?= json_encode($trendLbl) ?>,
                datasets: [
                    { label: <?= json_encode($t('Sent', 'Zilizotumwa')) ?>, data: <?= json_encode(array_values($trend)) ?>, backgroundColor: '#0d6efd', borderRadius: 4 },
                    { label: <?= json_encode($t('Bought', 'Zilizonunuliwa')) ?>, data: <?= json_encode(array_values($bought12)) ?>, backgroundColor: '#20c997', borderRadius: 4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } },
                       scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }
})();
(function () {
    const t = (en, sw) => <?= $is_sw ? 'true' : 'false' ?> ? sw : en;
    $('#senderForm').on('submit', function (e) {
        e.preventDefault();
        const $b = $('#btnRequest').prop('disabled', true);
        $.post('<?= getUrl('api/sms/request_sender') ?>', $(this).serialize(), null, 'json')
            .done(res => Swal.fire({ icon: res.success ? 'success' : 'error', text: res.message }).then(() => { if (res.success) location.reload(); }))
            .fail(x => Swal.fire({ icon: 'error', text: (x.responseJSON && x.responseJSON.message) || t('Could not send the request.', 'Imeshindwa kutuma ombi.') }))
            .always(() => $b.prop('disabled', false));
    });
    $('#btnTest').on('click', function () {
        Swal.fire({ title: t('Send a test SMS', 'Tuma SMS ya jaribio'), input: 'tel', inputPlaceholder: '0712 345 678',
                    inputLabel: t('It uses 1 SMS from the balance.', 'Inatumia SMS 1 kutoka kwenye salio.'),
                    showCancelButton: true, confirmButtonText: t('Send', 'Tuma') }).then(r => {
            if (!r.isConfirmed) return;
            $.post('<?= getUrl('api/sms/test_connection') ?>', { test_phone: r.value || '' }, null, 'json')
                .done(res => Swal.fire({ icon: res.success ? 'success' : 'error', text: res.message }).then(() => location.reload()))
                .fail(() => Swal.fire({ icon: 'error', text: t('Test failed.', 'Jaribio limeshindwa.') }));
        });
    });
})();
</script>
