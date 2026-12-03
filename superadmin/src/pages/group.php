<?php
/** One group: its details, its recent requests and its history. */

$g = data_group((string) $param);
if (!$g) {
    not_found();
}
$allowed = vk_admin_allowed_actions($g['status'], (bool) (int) $g['is_demo']);
$pending = group_has_pending($g['subdomain']);
$actionError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, $allowed, true)) {
        $actionError = 'That action is not available for a group that is ' . $g['status'] . '.';
    } elseif ($pending) {
        $actionError = 'A request for this group is still waiting or running. Wait for it to finish.';
    } elseif ($action === 'archive' && trim((string) ($_POST['confirm'] ?? '')) !== $g['subdomain']) {
        $actionError = "To archive, type the address '{$g['subdomain']}' exactly.";
    } elseif ($action === 'clear_demo' && trim((string) ($_POST['confirm'] ?? '')) !== $g['subdomain']) {
        $actionError = "To clear the demo data, type the address '{$g['subdomain']}' exactly.";
    } elseif ($action === 'features') {
        // Every known feature is sent: a ticked box is on, an unticked one is off.
        $want = [];
        foreach (array_keys(vk_feature_catalog()) as $k) {
            $want[$k] = !empty($_POST['feature'][$k]);
        }
        if ($want === vk_features_parse($g['features'] ?? null)) {
            $actionError = 'Nothing changed.';
        } else {
            $id = queue_request((int) $me['id'], 'features', $g['subdomain'], ['features' => $want]);
            $_SESSION['flash'] = "Request #$id saved. The worker on the server picks it up within a minute.";
            redirect("/requests/$id");
        }
    } elseif ($action === 'sms') {
        // SMS through BJP's NextSMS account: settings, a purchase or its correction, or an
        // answer to the group's Sender ID request.
        $op = (string) ($_POST['op'] ?? '');
        $params = match ($op) {
            'settings' => ['op' => 'settings', 'enabled' => !empty($_POST['sms_enabled']),
                           'price' => is_numeric($_POST['sms_price'] ?? '') ? round((float) $_POST['sms_price'], 2) : -1],
            'buy'      => ['op' => 'buy', 'sms' => ctype_digit((string) ($_POST['sms_count'] ?? '')) ? (int) $_POST['sms_count'] : -1,
                           'date' => trim((string) ($_POST['bought_on'] ?? '')), 'ref' => trim((string) ($_POST['reference'] ?? '')),
                           'note' => trim((string) ($_POST['note'] ?? '')), 'by' => (string) $me['username']],
            'reverse'  => ['op' => 'reverse', 'id' => ctype_digit((string) ($_POST['purchase_id'] ?? '')) ? (int) $_POST['purchase_id'] : 0,
                           'note' => trim((string) ($_POST['note'] ?? '')), 'by' => (string) $me['username']],
            'approve'  => ['op' => 'approve', 'name' => strtoupper(trim((string) ($_POST['sender_id'] ?? '')))],
            'reject'   => ['op' => 'reject', 'note' => trim((string) ($_POST['note'] ?? ''))],
            default    => ['op' => ''],
        };
        $errors = vk_req_validate('sms', $g['subdomain'], $params);
        if ($errors) {
            $actionError = implode(' ', $errors);
        } else {
            $id = queue_request((int) $me['id'], 'sms', $g['subdomain'], $params);
            $_SESSION['flash'] = "Request #$id saved. The worker on the server picks it up within a minute.";
            redirect("/requests/$id");
        }
    } else {
        $id = queue_request((int) $me['id'], $action, $g['subdomain']);
        $_SESSION['flash'] = "Request #$id saved. The worker on the server picks it up within a minute.";
        redirect("/requests/$id");
    }
}
$backup = data_last_backup($g['subdomain']);
$disk = data_disk_use($g['subdomain']);
$requests = data_requests('', $g['subdomain'], 10);
$history = data_history($g['subdomain'], 10);
$now = time();
$base = (string) admin_config()['base_domain'];
$features = vk_features_parse($g['features'] ?? null);
$hasFeatureColumn = array_key_exists('features', $g);
$hasSms = array_key_exists('sms', $g);
$sms = vk_sms_parse($g['sms'] ?? null);
$smsUsage = data_sms_usage((int) $g['id']);
$smsPurchases = data_sms_purchases((int) $g['id']);
$smsSent = (int) (data_sms_balances()[(int) $g['id']]['sent'] ?? 0);

layout($g['name'], 'groups', static function () use ($g, $backup, $disk, $requests, $history, $now, $base, $allowed, $pending, $actionError, $features, $hasFeatureColumn, $hasSms, $sms, $smsUsage, $smsPurchases, $smsSent) {
    $url = 'https://' . $g['subdomain'] . '.' . $base;
    $guide = $url . '/guide';
    $bk = vk_admin_backup_state($backup[1] ?? null, $now);
    $canAct = !$pending && $allowed; ?>
  <div class="vk-crumb"><a href="/groups">Groups</a> / <?= e($g['name']) ?></div>
  <div class="vk-hero">
    <div>
      <h1><?= e($g['name']) ?></h1>
      <a class="addr" href="<?= e($url) ?>" target="_blank" rel="noopener"><i class="bi bi-globe2 me-1"></i><?= e($g['subdomain'] . '.' . $base) ?></a>
      <div class="tags">
        <?= status_badge($g['status']) ?>
        <?php if ((int) $g['is_demo']): ?><span class="vk-chip">Demo group</span><?php endif; ?>
        <?php foreach (vk_feature_catalog() as $k => $f): if (!$features[$k]): ?><span class="vk-chip"><?= e($f['label']) ?> off</span><?php endif; endforeach; ?>
        <?php if ($sms['status'] === 'requested'): ?><span class="vk-chip demo">Sender ID request</span><?php endif; ?>
      </div>
    </div>
    <?php if ($g['status'] === 'active'): ?>
    <div class="btns">
      <a class="btn btn-light" href="<?= e($url) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>Open site</a>
      <a class="btn btn-outline-light" href="<?= e($guide) ?>?lang=en" target="_blank" rel="noopener"><i class="bi bi-book me-1"></i>Guide (EN)</a>
      <a class="btn btn-outline-light" href="<?= e($guide) ?>?lang=sw" target="_blank" rel="noopener">Mwongozo (SW)</a>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($actionError): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i><?= e($actionError) ?></div><?php endif; ?>
  <?php if ($pending): ?><div class="alert alert-warning"><i class="bi bi-hourglass-split me-1"></i>A request for this group is waiting or running. Actions come back when it finishes. <a href="/requests?status=waiting">See requests</a></div><?php endif; ?>

  <div class="vk-stats">
    <div class="vk-stat <?= $bk === 'ok' ? 'green' : ($bk === 'late' ? 'amber' : 'red') ?>"><span class="ic"><i class="bi bi-shield-check"></i></span>
      <span><span class="num d-block fs-6"><?= $backup ? e(vk_admin_when($backup[1], $now)) : 'None found' ?></span><span class="lbl d-block">Last backup</span></span></div>
    <div class="vk-stat"><span class="ic"><i class="bi bi-hdd"></i></span>
      <span><span class="num d-block fs-6"><?= $disk === null ? 'Unknown' : e(vk_admin_bytes($disk)) ?></span><span class="lbl d-block">Disk used</span></span></div>
    <div class="vk-stat grey"><span class="ic"><i class="bi bi-calendar3"></i></span>
      <span><span class="num d-block fs-6"><?= e(date('j M Y', db_time($g['created_at']))) ?></span><span class="lbl d-block">Created</span></span></div>
  </div>

  <div class="row g-3">
    <div class="col-xl-7">
      <div class="vk-card h-100">
        <h2><i class="bi bi-info-circle"></i>Details</h2>
        <dl class="row vk-dl mb-0">
          <dt class="col-sm-4">Address</dt>
          <dd class="col-sm-8"><a href="<?= e($url) ?>" rel="noopener" target="_blank"><?= e($g['subdomain'] . '.' . $base) ?></a></dd>
          <dt class="col-sm-4">Group guide</dt>
          <dd class="col-sm-8"><?php $guide = 'https://' . $g['subdomain'] . '.' . $base . '/guide'; ?>
            <a href="<?= e($guide) ?>?lang=en" rel="noopener" target="_blank">English</a> &middot;
            <a href="<?= e($guide) ?>?lang=sw" rel="noopener" target="_blank">Kiswahili</a>
            <div class="form-text">Send this link (or its Download PDF) to the group. The password goes separately.</div></dd>
          <?php $others = array_values(array_diff($g['hosts'], [$g['subdomain'] . '.' . $base])); if ($others): ?>
          <dt class="col-sm-4">Also reached at</dt><dd class="col-sm-8"><?= e(implode(', ', $others)) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4">Database</dt><dd class="col-sm-8"><code><?= e($g['db_name']) ?></code></dd>
          <dt class="col-sm-4">Created</dt><dd class="col-sm-8"><?= e(date('j M Y H:i', db_time($g['created_at']))) ?></dd>
          <?php if ($g['suspended_at']): ?><dt class="col-sm-4">Suspended</dt><dd class="col-sm-8"><?= e(date('j M Y H:i', db_time($g['suspended_at']))) ?></dd><?php endif; ?>
          <?php if ($g['archived_at']): ?><dt class="col-sm-4">Archived</dt><dd class="col-sm-8"><?= e(date('j M Y H:i', db_time($g['archived_at']))) ?></dd><?php endif; ?>
          <dt class="col-sm-4">Last backup</dt>
          <dd class="col-sm-8"><span class="vk-bk <?= $bk ?>"><?= $backup ? e(vk_admin_when($backup[1], $now)) : 'No backup found' ?></span><?php if ($backup): ?> <span class="small text-secondary">(<?= e($backup[0]) ?>)</span><?php endif; ?></dd>
          <dt class="col-sm-4">Demo group</dt><dd class="col-sm-8"><?= (int) $g['is_demo'] ? 'Yes: sample data' : 'No' ?></dd>
        </dl>
      </div>
    </div>

    <div class="col-xl-5">
      <div class="vk-card h-100">
        <h2><i class="bi bi-lightning-charge"></i>Actions</h2>
        <?php if (!$allowed): ?>
          <p class="small text-secondary mb-0">No actions for a group that is <?= e($g['status']) ?>.<?php if ($g['status'] === 'archived'): ?> An archived group can only be brought back from the server.<?php endif; ?></p>
        <?php else: ?>
          <?php if (in_array('suspend', $allowed, true)): ?>
          <div class="vk-action"><div class="txt"><strong>Suspend</strong><small>Members see the offline page. Nothing is deleted.</small></div>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="suspend"><button class="btn btn-warning btn-sm"<?= $canAct ? '' : ' disabled' ?>>Suspend</button></form></div>
          <?php endif; ?>
          <?php if (in_array('resume', $allowed, true)): ?>
          <div class="vk-action"><div class="txt"><strong>Resume</strong><small>Back online within a minute.</small></div>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resume"><button class="btn btn-primary btn-sm"<?= $canAct ? '' : ' disabled' ?>>Resume</button></form></div>
          <?php endif; ?>
          <div class="vk-action"><div class="txt"><strong>Https certificate</strong><small>Run again if the padlock is missing on this address.</small></div>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cert"><button class="btn btn-outline-secondary btn-sm"<?= $canAct ? '' : ' disabled' ?>>Retry</button></form></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-12">
      <div class="vk-card">
        <h2><i class="bi bi-toggles"></i>Features</h2>
        <p class="help">What this group has. A feature that is off disappears for everyone in the group, leaders included. Nothing is deleted: switching it back on brings it all back.</p>
        <?php if (!$hasFeatureColumn): ?>
          <p class="small text-danger mb-0">The registry has no features column yet. Run <code>database/control/add_tenant_features.sql</code> as MySQL root.</p>
        <?php else: ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="features">
          <div class="row g-2">
          <?php foreach (vk_feature_catalog() as $k => $f): ?>
          <div class="col-md-6"><label class="vk-switch form-switch" for="feature-<?= e($k) ?>">
            <input class="form-check-input" type="checkbox" role="switch" id="feature-<?= e($k) ?>" name="feature[<?= e($k) ?>]" value="1"<?= $features[$k] ? ' checked' : '' ?><?= ($pending || !in_array('features', $allowed, true)) ? ' disabled' : '' ?>>
            <span><strong><?= e($f['label']) ?></strong><small><?= e($f['help']) ?></small></span>
          </label></div>
          <?php endforeach; ?>
          </div>
          <?php if (!$pending && in_array('features', $allowed, true)): ?>
          <button class="btn btn-primary btn-sm mt-1">Save features</button>
          <span class="form-text ms-2">Takes effect within a minute, when the worker runs.</span>
          <?php endif; ?>
        </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-12">
      <div class="vk-card">
        <h2><i class="bi bi-chat-dots"></i>SMS</h2>
        <p class="help">SMS goes through BJP's NextSMS account, with the group's own Sender ID. SMS are prepaid: record each bundle the group pays for. When its balance runs out sending stops, and the group sees why.</p>
        <?php if (!$hasSms): ?>
          <p class="small text-danger mb-0">The registry has no SMS column yet. Run <code>database/control/add_sms.sql</code> as MySQL root.</p>
        <?php else:
          $smsOk = !$pending && in_array('sms', $allowed, true);
          $left = max(0, $sms['bought'] - $smsSent);
          $low = vk_sms_low($left, $sms['bought']);
          $reversed = array_column(array_filter($smsPurchases, static fn($p) => $p['reverses_id'] !== null), 'reverses_id');
          $paid = array_sum(array_map(static fn($p) => (float) $p['amount'], $smsPurchases)); ?>
        <div class="vk-stats">
          <div class="vk-stat <?= $sms['sender_id'] !== '' ? 'green' : 'grey' ?>"><span class="ic"><i class="bi bi-person-badge"></i></span>
            <span><span class="num d-block fs-6"><?= $sms['sender_id'] !== '' ? e($sms['sender_id']) : 'None' ?></span><span class="lbl d-block">Sender ID<?= $sms['enabled'] ? '' : ' (SMS off)' ?></span></span></div>
          <div class="vk-stat"><span class="ic"><i class="bi bi-bag-check"></i></span>
            <span><span class="num d-block fs-6"><?= number_format($sms['bought']) ?></span><span class="lbl d-block">SMS bought (TSh <?= number_format($paid) ?>)</span></span></div>
          <div class="vk-stat"><span class="ic"><i class="bi bi-send"></i></span>
            <span><span class="num d-block fs-6"><?= number_format($smsSent) ?></span><span class="lbl d-block">SMS sent<?= $sms['count_from'] ? ' since ' . e(date('j M Y', strtotime($sms['count_from']))) : '' ?></span></span></div>
          <div class="vk-stat <?= $left === 0 ? 'red' : ($low ? 'amber' : 'green') ?>"><span class="ic"><i class="bi bi-wallet2"></i></span>
            <span><span class="num d-block fs-6"><?= number_format($left) ?></span><span class="lbl d-block">SMS left</span></span></div>
        </div>

        <?php if ($sms['status'] === 'requested'): ?>
        <div class="alert alert-warning">
          <strong>Sender ID request: <?= e($sms['requested_name']) ?></strong>
          <span class="small text-secondary">asked <?= $sms['requested_at'] ? e(vk_admin_when(db_time($sms['requested_at']), $now)) : '' ?></span>
          <?php if ($sms['request_reason'] !== ''): ?><div class="small">"<?= e($sms['request_reason']) ?>"</div><?php endif; ?>
          <div class="small mt-1">Register it with NextSMS first, then approve it with the name exactly as NextSMS shows it.</div>
          <?php if ($smsOk): ?>
          <div class="row g-2 mt-1">
            <form method="post" class="col-md-6 d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="approve">
              <input class="form-control form-control-sm" name="sender_id" value="<?= e($sms['requested_name']) ?>" maxlength="11" required>
              <button class="btn btn-success btn-sm">Approve</button></form>
            <form method="post" class="col-md-6 d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="reject">
              <input class="form-control form-control-sm" name="note" placeholder="Reason the group will see" maxlength="300" required>
              <button class="btn btn-outline-danger btn-sm">Reject</button></form>
          </div>
          <?php endif; ?>
        </div>
        <?php elseif ($sms['status'] === 'rejected'): ?>
          <p class="small text-secondary">Last request <strong><?= e($sms['requested_name']) ?></strong> was rejected: <?= e($sms['decision_note']) ?></p>
        <?php endif; ?>

        <?php if ($smsOk): ?>
        <div class="row g-3">
          <div class="col-lg-7">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="settings">
              <label class="vk-switch form-switch mb-2" for="sms_enabled">
                <input class="form-check-input" type="checkbox" role="switch" id="sms_enabled" name="sms_enabled" value="1"<?= $sms['enabled'] ? ' checked' : '' ?>>
                <span><strong>SMS on</strong><small>Off stops all sending for this group.</small></span></label>
              <div class="row g-2">
                <div class="col-6"><label class="form-label small" for="sms_price">Price per SMS (TSh)</label>
                  <input class="form-control form-control-sm" id="sms_price" name="sms_price" type="number" min="0" max="10000" step="0.01" value="<?= e((string) $sms['price']) ?>" required></div>
              </div>
              <button class="btn btn-primary btn-sm mt-2">Save SMS settings</button>
            </form>
          </div>
          <div class="col-lg-5">
            <details<?= $sms['sender_id'] === '' && $sms['status'] !== 'requested' ? ' open' : '' ?>>
              <summary class="small fw-semibold">Set the Sender ID directly</summary>
              <form method="post" class="d-flex gap-2 mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="approve">
                <input class="form-control form-control-sm" name="sender_id" value="<?= e($sms['sender_id']) ?>" placeholder="UKUUMSAKUZI" maxlength="11" required>
                <button class="btn btn-outline-primary btn-sm">Set</button></form>
              <div class="form-text">For a name already registered with NextSMS. Exactly as NextSMS shows it.</div>
            </details>
          </div>
        </div>
        <?php endif; ?>

        <h3 class="h6 mt-4 mb-2">SMS purchases</h3>
        <?php if ($smsOk): ?>
        <form method="post" class="row g-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="buy">
          <div class="col-6 col-md-3"><label class="form-label small" for="sms_count">SMS bought</label>
            <input class="form-control form-control-sm" id="sms_count" name="sms_count" type="number" min="1" max="1000000" required></div>
          <div class="col-6 col-md-2"><label class="form-label small" for="bought_on">Paid on</label>
            <input class="form-control form-control-sm" id="bought_on" name="bought_on" type="date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
          <div class="col-6 col-md-2"><label class="form-label small" for="reference">Payment reference</label>
            <input class="form-control form-control-sm" id="reference" name="reference" maxlength="100" placeholder="M-Pesa receipt"></div>
          <div class="col-8 col-md-2"><label class="form-label small" for="buy_note">Note</label>
            <input class="form-control form-control-sm" id="buy_note" name="note" maxlength="300"></div>
          <div class="col-4 col-md-1"><button class="btn btn-primary btn-sm w-100">Record</button></div>
          <div class="col-12 form-text mt-0">The amount is worked out: SMS × TSh <?= e(rtrim(rtrim(number_format((float) $sms['price'], 2), '0'), '.')) ?>. The group can send them as soon as the request has run.</div>
        </form>
        <?php endif; ?>
        <?php if (!$smsPurchases): ?>
          <p class="small text-secondary">No purchases yet: the group can't send any SMS.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>#</th><th>Paid on</th><th class="text-end">SMS</th><th class="text-end">Amount</th><th>Reference</th><th>Note</th><th>By</th><th></th></tr></thead>
          <tbody><?php foreach ($smsPurchases as $p): $neg = (int) $p['sms'] < 0; ?>
            <tr class="<?= $neg || in_array($p['id'], $reversed) ? 'text-secondary' : '' ?>">
              <td><?= (int) $p['id'] ?></td>
              <td class="text-nowrap"><?= e(date('j M Y', strtotime($p['bought_on']))) ?></td>
              <td class="text-end"><?= ($neg ? '' : '+') . number_format((int) $p['sms']) ?></td>
              <td class="text-end text-nowrap">TSh <?= number_format((float) $p['amount']) ?></td>
              <td><?= e($p['reference']) ?></td>
              <td class="small"><?= $neg ? '<span class="vk-chip">reverses #' . (int) $p['reverses_id'] . '</span> ' : '' ?><?= e($p['note']) ?></td>
              <td class="small"><?= e($p['created_by']) ?></td>
              <td class="text-end"><?php if ($smsOk && !$neg && !in_array($p['id'], $reversed)): ?>
                <details><summary class="small text-danger">Reverse</summary>
                  <form method="post" class="d-flex gap-1 mt-1"><?= csrf_field() ?><input type="hidden" name="action" value="sms"><input type="hidden" name="op" value="reverse">
                    <input type="hidden" name="purchase_id" value="<?= (int) $p['id'] ?>">
                    <input class="form-control form-control-sm" name="note" placeholder="Why (the group sees it)" maxlength="300" required>
                    <button class="btn btn-outline-danger btn-sm">Reverse</button></form></details>
              <?php elseif (in_array($p['id'], $reversed)): ?><span class="small">reversed</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>

        <?php if ($smsUsage): ?>
        <h3 class="h6 mt-4 mb-2">Sent by month</h3>
        <div class="table-responsive mt-3"><table class="table table-sm mb-0">
          <thead><tr><th>Month</th><th>Messages</th><th>SMS</th><th>Failed</th><th>Worth</th></tr></thead>
          <tbody><?php foreach ($smsUsage as $u): ?>
            <tr><td><?= e(date('M Y', strtotime($u['ym'] . '-01'))) ?></td><td><?= number_format((int) $u['messages']) ?></td><td><?= number_format((int) $u['parts']) ?></td>
                <td><?= number_format((int) $u['failed']) ?></td><td>TSh <?= number_format((float) $u['cost']) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($canAct && (in_array('archive', $allowed, true) || in_array('clear_demo', $allowed, true))): ?>
    <div class="col-12">
      <div class="vk-danger">
        <div class="hd"><i class="bi bi-exclamation-octagon"></i>Danger zone</div>
        <?php if (in_array('clear_demo', $allowed, true)): ?>
        <details>
          <summary>Clear demo data<small>when this prospect signs up</small></summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_demo">
            <p class="small mb-2">Removes every sample member, contribution, loan, fine and expense. The Chairperson's login, the group's name and the settings they changed stay. The group then becomes a real group, and this cannot be undone. Type <code><?= e($g['subdomain']) ?></code> to confirm.</p>
            <input class="form-control form-control-sm mb-2" name="confirm" autocomplete="off" required>
            <button class="btn btn-outline-danger btn-sm">Clear demo data</button></form>
        </details>
        <?php endif; ?>
        <?php if (in_array('archive', $allowed, true)): ?>
        <details>
          <summary>Archive group<small>final backup, then offline for good</small></summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="archive">
            <p class="small mb-2">Takes a final backup, then takes the group offline for good. Nothing is deleted. Type <code><?= e($g['subdomain']) ?></code> to confirm.</p>
            <input class="form-control form-control-sm mb-2" name="confirm" autocomplete="off" required>
            <button class="btn btn-danger btn-sm">Archive <?= e($g['name']) ?></button></form>
        </details>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="col-lg-6">
      <div class="vk-card flush h-100">
        <div class="p-3 pb-0"><h2><i class="bi bi-hourglass-split"></i>Recent requests</h2></div>
        <?php if (!$requests): ?><p class="text-secondary small px-3 pb-3 mb-0">None yet.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover mb-0">
          <thead><tr><th>#</th><th>Action</th><th>Status</th><th>Asked</th></tr></thead>
          <tbody><?php foreach ($requests as $r): ?>
            <tr><td><a href="/requests/<?= (int) $r['id'] ?>">#<?= (int) $r['id'] ?></a></td><td><?= e(req_label($r['action'])) ?></td>
                <td><?= status_badge($r['status']) ?></td><td class="small text-secondary"><?= e(vk_admin_when(db_time($r['created_at']), $now)) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="vk-card h-100">
        <div class="d-flex justify-content-between"><h2><i class="bi bi-clock-history"></i>History</h2><a class="small" href="/history?group=<?= e($g['subdomain']) ?>">All</a></div>
        <?php if (!$history): ?><p class="text-secondary small mb-0">Nothing recorded yet.</p><?php else: ?>
        <ul class="vk-timeline"><?php foreach ($history as $h): ?>
          <li><span class="when"><?= e(vk_admin_when(db_time($h['created_at']), $now)) ?></span>
              <span class="what"><?= e($h['action']) ?> <span class="text-secondary small">by <?= e($h['actor_name']) ?></span></span>
              <?= status_badge($h['result']) ?></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php });
