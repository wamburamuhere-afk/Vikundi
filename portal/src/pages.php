<?php
/**
 * portal/src/pages.php — the portal's screens. Flow:
 *   phone → (has a password) password → groups
 *         → (first time)     SMS code → set password → groups
 *   "Forgot password?" → SMS code → set password → groups
 *   groups → Open (POST /open) → the group's /sso with a 60-second ticket
 */

function page_phone(): void
{
    if (portal_account()) {
        redirect('/groups');
    }
    $err = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $phone = vk_portal_phone($_POST['phone'] ?? '');
        if (ip_count('phone_lookup', 15) >= 30) {
            $err = t('Majaribio mengi mno. Subiri dakika 15.', 'Too many tries. Please wait 15 minutes.');
        } elseif ($phone === '') {
            $err = t('Weka namba ya simu sahihi, mfano 0712 345 678.', 'Enter a valid phone number, e.g. 0712 345 678.');
        } else {
            audit($phone, 'phone_lookup');
            if (!my_groups($phone)) {
                $err = t('Namba hii haipo kwenye kikundi chochote kinachotumia huduma hii bado. Tumia anwani ya kikundi chako, au wasiliana na viongozi wako.',
                         'This number is not in any group using this service yet. Use your group\'s own address, or contact your leaders.');
            } else {
                $_SESSION['phone'] = $phone;
                unset($_SESSION['code_ok_at']);
                if (account_by_phone($phone)) {
                    redirect('/password');
                }
                $_SESSION['purpose'] = 'setup';
                $err = send_code($phone, 'setup');
                if ($err === null) {
                    redirect('/code');
                }
            }
        }
    }
    layout(t('Ingia', 'Sign in'), static function () use ($err): void { ?>
        <h1 class="h4 mb-1"><?= e(t('Karibu', 'Welcome')) ?></h1>
        <p class="text-muted small mb-3"><?= e(t('Ingia mara moja, uone vikundi vyako vyote.', 'Sign in once and see all your groups.')) ?></p>
        <?= error_box($err) ?>
        <form method="post" action="/" novalidate>
          <?= csrf_field() ?>
          <label class="form-label small fw-semibold" for="phone"><?= e(t('Namba ya simu', 'Phone number')) ?></label>
          <input class="form-control form-control-lg mb-3" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" required value="<?= e($_POST['phone'] ?? '') ?>">
          <button class="btn btn-primary btn-lg w-100"><?= e(t('Endelea', 'Continue')) ?></button>
        </form>
    <?php });
}

function pending_phone(): string
{
    $phone = (string) ($_SESSION['phone'] ?? '');
    if ($phone === '') {
        redirect('/');
    }
    return $phone;
}

function page_password(): void
{
    if (portal_account()) {
        redirect('/groups');
    }
    $phone = pending_phone();
    $err = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (ip_count('login_failed', 15) >= 20) {
            $err = t('Majaribio mengi mno. Subiri dakika 15.', 'Too many tries. Please wait 15 minutes.');
        } else {
            [$id, $err] = check_password($phone, (string) ($_POST['password'] ?? ''));
            if ($id !== null) {
                portal_sign_in($id);
                redirect('/groups');
            }
        }
    }
    layout(t('Nenosiri', 'Password'), static function () use ($err, $phone): void { ?>
        <h1 class="h4 mb-1"><?= e(t('Weka nenosiri', 'Enter your password')) ?></h1>
        <p class="text-muted small mb-3"><?= e(vk_portal_mask_phone($phone)) ?> · <a href="/"><?= e(t('Badilisha namba', 'Change number')) ?></a></p>
        <?= error_box($err) ?>
        <form method="post" action="/password">
          <?= csrf_field() ?>
          <input type="hidden" name="username" value="<?= e($phone) ?>" autocomplete="username">
          <label class="form-label small fw-semibold" for="password"><?= e(t('Nenosiri', 'Password')) ?></label>
          <input class="form-control form-control-lg mb-3" id="password" name="password" type="password" autocomplete="current-password" required autofocus>
          <button class="btn btn-primary btn-lg w-100"><?= e(t('Ingia', 'Sign in')) ?></button>
        </form>
        <form method="post" action="/forgot" class="text-center mt-3">
          <?= csrf_field() ?>
          <button class="vp-link"><?= e(t('Umesahau nenosiri?', 'Forgot password?')) ?></button>
        </form>
    <?php });
}

function page_forgot(): void
{
    $phone = pending_phone();
    $_SESSION['purpose'] = 'reset';
    unset($_SESSION['code_ok_at']);
    $err = send_code($phone, 'reset');
    if ($err !== null) {
        flash($err);
        redirect('/password');
    }
    redirect('/code');
}

function page_code(): void
{
    if (portal_account()) {
        redirect('/groups');
    }
    $phone = pending_phone();
    $purpose = ($_SESSION['purpose'] ?? 'setup') === 'reset' ? 'reset' : 'setup';
    $err = null;
    $info = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_POST['do'] ?? '') === 'resend') {
            $err = send_code($phone, $purpose);
            $info = $err === null ? t('Tumetuma namba mpya.', 'We sent a new code.') : null;
        } else {
            $err = check_code($phone, $purpose, (string) ($_POST['code'] ?? ''));
            if ($err === null) {
                $_SESSION['code_ok_at'] = time();
                redirect('/set-password');
            }
        }
    }
    layout(t('Namba ya uthibitisho', 'Verification code'), static function () use ($err, $info, $phone): void { ?>
        <h1 class="h4 mb-1"><?= e(t('Angalia SMS yako', 'Check your SMS')) ?></h1>
        <p class="text-muted small mb-3"><?= e(t('Tumetuma namba ya tarakimu 6 kwenda', 'We sent a 6-digit code to')) ?> <strong><?= e(vk_portal_mask_phone($phone)) ?></strong>.</p>
        <?php if ($info): ?><div class="alert alert-success py-2 small"><?= e($info) ?></div><?php endif; ?>
        <?= error_box($err) ?>
        <form method="post" action="/code">
          <?= csrf_field() ?>
          <label class="form-label small fw-semibold" for="code"><?= e(t('Namba', 'Code')) ?></label>
          <input class="form-control form-control-lg mb-3 vp-code" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus>
          <button class="btn btn-primary btn-lg w-100"><?= e(t('Thibitisha', 'Verify')) ?></button>
        </form>
        <form method="post" action="/code" class="text-center mt-3">
          <?= csrf_field() ?><input type="hidden" name="do" value="resend">
          <button class="vp-link"><?= e(t('Sijapata SMS — tuma tena', 'No SMS? Send again')) ?></button>
        </form>
        <p class="text-center small mt-2"><a href="/"><?= e(t('Badilisha namba', 'Change number')) ?></a></p>
    <?php });
}

function page_set_password(): void
{
    $phone = pending_phone();
    if (time() - (int) ($_SESSION['code_ok_at'] ?? 0) > 900) {
        unset($_SESSION['code_ok_at']);
        flash(t('Muda umeisha. Anza tena.', 'That took too long. Please start again.'));
        redirect('/');
    }
    $err = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $pw = (string) ($_POST['password'] ?? '');
        $why = $pw !== (string) ($_POST['password2'] ?? '') ? 'match' : vk_portal_password_problem($pw, $phone);
        if ($why !== null) {
            $err = vk_portal_password_message($why, sw());
        } else {
            $id = save_password($phone, $pw);
            portal_sign_in($id);
            flash(t('Nenosiri limehifadhiwa. Karibu!', 'Password saved. Welcome!'));
            redirect('/groups');
        }
    }
    layout(t('Weka nenosiri', 'Set a password'), static function () use ($err, $phone): void { ?>
        <h1 class="h4 mb-1"><?= e(t('Chagua nenosiri', 'Choose a password')) ?></h1>
        <p class="text-muted small mb-3"><?= e(t('Utalitumia kuingia hapa kwa vikundi vyako vyote. Angalau herufi au namba 6.', 'You will use it here for all your groups. At least 6 characters.')) ?></p>
        <?= error_box($err) ?>
        <form method="post" action="/set-password">
          <?= csrf_field() ?>
          <input type="hidden" name="username" value="<?= e($phone) ?>" autocomplete="username">
          <label class="form-label small fw-semibold" for="password"><?= e(t('Nenosiri jipya', 'New password')) ?></label>
          <input class="form-control form-control-lg mb-2" id="password" name="password" type="password" autocomplete="new-password" minlength="6" required autofocus>
          <label class="form-label small fw-semibold" for="password2"><?= e(t('Rudia nenosiri', 'Repeat the password')) ?></label>
          <input class="form-control form-control-lg mb-3" id="password2" name="password2" type="password" autocomplete="new-password" minlength="6" required>
          <button class="btn btn-primary btn-lg w-100"><?= e(t('Hifadhi na uingie', 'Save and sign in')) ?></button>
        </form>
    <?php });
}

function page_groups(): void
{
    $me = portal_account() ?? redirect('/');
    $groups = my_groups($me['phone']);
    layout(t('Vikundi Vyangu', 'My Groups'), static function () use ($groups, $me): void { ?>
        <h1 class="h4 mb-1"><?= e(t('Vikundi Vyangu', 'My Groups')) ?></h1>
        <p class="text-muted small mb-3"><?= e(vk_portal_mask_phone($me['phone'])) ?></p>
        <?php if (!$groups): ?>
          <div class="text-center text-muted py-4"><i class="bi bi-people fs-1 d-block mb-2"></i><?= e(t('Hakuna kikundi kinachopatikana kwa namba hii kwa sasa.', 'No group is available for this number right now.')) ?></div>
        <?php endif; ?>
        <?php foreach ($groups as $g): ?>
          <form method="post" action="/open" class="vp-group">
            <?= csrf_field() ?><input type="hidden" name="g" value="<?= (int) $g['tenant_id'] ?>">
            <span class="vp-avatar"><?= e(mb_strtoupper(mb_substr($g['group_name'], 0, 1))) ?></span>
            <span class="vp-gtext"><strong><?= e($g['group_name']) ?></strong><small><?= e($g['name']) ?><?= $g['role'] !== '' ? ' · ' . e($g['role']) : '' ?></small></span>
            <button class="btn btn-primary btn-sm"><?= e(t('Fungua', 'Open')) ?> <i class="bi bi-box-arrow-up-right"></i></button>
          </form>
        <?php endforeach; ?>
    <?php });
}

function page_open(): void
{
    $me = portal_account() ?? redirect('/');
    $tid = (int) ($_POST['g'] ?? 0);
    foreach (my_groups($me['phone']) as $g) {
        if ((int) $g['tenant_id'] === $tid) {
            $key = private_key();
            if ($key === '') {
                error_log('Vikundi portal: private key missing or unreadable.');
                flash(t('Samahani, hatukuweza kufungua kikundi sasa. Jaribu tena baadaye.', 'Sorry, the group could not be opened right now. Please try later.'));
                redirect('/groups');
            }
            audit($me['phone'], 'open_group', $g['subdomain']);
            redirect(group_sso_url($g['subdomain'], vk_portal_ticket_make($g['subdomain'], (int) $g['user_id'], $me['phone'], $key)));
        }
    }
    audit($me['phone'], 'open_refused', (string) $tid);
    flash(t('Kikundi hicho hakipatikani kwa namba yako.', 'That group is not available for your number.'));
    redirect('/groups');
}

function page_logout(): void
{
    $me = portal_account();
    if ($me) {
        audit($me['phone'], 'logout');
    }
    $lang = $_SESSION['lang'] ?? 'sw';
    $_SESSION = ['lang' => $lang];
    session_regenerate_id(true);
    redirect('/');
}
