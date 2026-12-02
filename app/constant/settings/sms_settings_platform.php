<?php
/**
 * SMS Settings for a group on the shared server (included by sms_settings.php when
 * vk_sms_platform() is set): SMS goes through BJP's NextSMS account, so there is no
 * gateway to configure. Shows the approved Sender ID, this month's use against the
 * limit and its cost, and lets the leaders request a Sender ID.
 *
 * Expects $plat (vk_sms_platform()), $pdo, $is_sw.
 */
$usage   = vk_sms_month_usage($pdo);
$limit   = (int) $plat['monthly_limit'];
$pct     = $limit > 0 ? min(100, (int) round($usage['parts'] * 100 / $limit)) : 100;
$token   = (string) (vk_sms_account()['token'] ?? '') !== '';
$ready   = vk_sms_check($plat, $token, $usage['parts'], 0, $is_sw);
$t       = static fn(string $en, string $sw): string => $is_sw ? $sw : $en;
$money   = static fn(float $n): string => 'TSh ' . number_format($n, 0);
$barTone = $pct >= 100 ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : 'bg-success');
$canAsk  = $plat['status'] !== 'requested';

// Contribution reminders (includes/sms_reminders.php): switched on in Group Settings.
require_once __DIR__ . '/../../../includes/sms_reminders.php';
$gs      = $pdo->query("SELECT setting_key, setting_value FROM group_settings WHERE setting_key IN ('sms_reminders_enabled', 'sms_reminder_last_run', 'late_fine_day')")->fetchAll(PDO::FETCH_KEY_PAIR);
$remOn   = vk_rem_enabled($gs);
$remNext = vk_rem_next_date(new DateTimeImmutable('today'), (int) late_settings($gs)['fine_day']);
$remLast = json_decode((string) ($gs['sms_reminder_last_run'] ?? ''), true);

require_once __DIR__ . '/../../../header.php';
?>
<div class="container py-4" style="max-width: 860px;">
    <h2 class="mb-1"><i class="bi bi-phone-vibrate text-primary"></i> <?= $t('SMS Settings', 'Mipangilio ya SMS') ?></h2>
    <p class="text-muted"><?= $t('SMS for your group is provided by BJP Technologies. Your messages show your group\'s own Sender ID.',
                                 'SMS za kikundi chenu zinatolewa na BJP Technologies. Ujumbe wenu unaonyesha Sender ID ya kikundi chenu.') ?></p>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('Sender ID', 'Sender ID') ?></div>
                <?php if ($plat['sender_id'] !== ''): ?>
                    <div class="fs-4 fw-bold"><?= safe_output($plat['sender_id']) ?></div>
                    <?php if ($ready['ok'] || $usage['parts'] >= $limit): ?>
                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i><?= $t('Approved', 'Imeidhinishwa') ?></span>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="fs-5 text-muted"><?= $t('None yet', 'Bado hakuna') ?></div>
                <?php endif; ?>
                <?php if (!$ready['ok'] && $usage['parts'] < $limit): ?>
                    <div class="small text-danger mt-2"><i class="bi bi-exclamation-circle me-1"></i><?= safe_output($ready['reason']) ?></div>
                <?php endif; ?>
            </div></div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= $t('This month', 'Mwezi huu') ?> (<?= date('M Y') ?>)</div>
                <div class="fs-4 fw-bold"><?= number_format($usage['parts']) ?> <span class="fs-6 text-muted">/ <?= number_format($limit) ?> SMS</span></div>
                <div class="progress my-2" style="height:8px"><div class="progress-bar <?= $barTone ?>" style="width: <?= $pct ?>%"></div></div>
                <div class="small text-muted">
                    <?= number_format($usage['messages']) ?> <?= $t('messages', 'jumbe') ?> ·
                    <?= $t('cost', 'gharama') ?> <strong><?= $money($usage['cost']) ?></strong> ·
                    <?= $money((float) $plat['price']) ?> <?= $t('per SMS', 'kwa SMS') ?>
                </div>
                <?php if ($usage['parts'] >= $limit): ?>
                    <div class="small text-danger mt-1"><?= $t('The monthly limit is reached: sending is stopped until next month, or until BJP Technologies raises it.',
                                                              'Kikomo cha mwezi kimefikiwa: utumaji umesimama hadi mwezi ujao, au hadi BJP Technologies iongeze kikomo.') ?></div>
                <?php elseif ($pct >= 80): ?>
                    <div class="small text-warning mt-1"><?= $t('Over 80% of this month\'s SMS are used.', 'Zaidi ya 80% ya SMS za mwezi huu zimetumika.') ?></div>
                <?php endif; ?>
                <div class="small text-muted mt-1"><?= $t('A long message counts as 2 or more SMS (160 characters each; 70 with emoji).',
                                                          'Ujumbe mrefu unahesabiwa SMS 2 au zaidi (herufi 160 kila moja; 70 ukiwa na emoji).') ?></div>
            </div></div>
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
                        <?php if ((int) $remLast['skipped'] > 0): ?> · <span class="text-warning"><?= (int) $remLast['skipped'] ?> <?= $t('skipped (monthly limit reached)', 'zimerukwa (kikomo cha mwezi kimefikiwa)') ?></span><?php endif; ?>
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

<script>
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
                    inputLabel: t('It counts as 1 SMS of this month\'s limit.', 'Inahesabiwa SMS 1 ya kikomo cha mwezi huu.'),
                    showCancelButton: true, confirmButtonText: t('Send', 'Tuma') }).then(r => {
            if (!r.isConfirmed) return;
            $.post('<?= getUrl('api/sms/test_connection') ?>', { test_phone: r.value || '' }, null, 'json')
                .done(res => Swal.fire({ icon: res.success ? 'success' : 'error', text: res.message }).then(() => location.reload()))
                .fail(() => Swal.fire({ icon: 'error', text: t('Test failed.', 'Jaribio limeshindwa.') }));
        });
    });
})();
</script>
