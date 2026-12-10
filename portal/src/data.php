<?php
/**
 * portal/src/data.php — everything the portal reads and writes in vikundi_control:
 * the directory (read only), its own accounts, SMS codes and audit.
 */

require_once __DIR__ . '/../../includes/sms_platform.php'; // vk_sms_account, vk_nextsms_send

function audit(?string $phone, string $event, ?string $detail = null): void
{
    try {
        portal_db()->prepare('INSERT INTO portal_audit (phone, event, detail, ip) VALUES (?, ?, ?, ?)')
            ->execute([$phone, $event, $detail === null ? null : mb_substr($detail, 0, 255), client_ip()]);
    } catch (Throwable $e) {
        error_log('Vikundi portal: audit failed: ' . $e->getMessage());
    }
}

/** How many times this IP did $event in the last $minutes. */
function ip_count(string $event, int $minutes): int
{
    $st = portal_db()->prepare('SELECT COUNT(*) FROM portal_audit WHERE ip = ? AND event = ? AND created_at > (NOW() - INTERVAL ? MINUTE)');
    $st->execute([client_ip(), $event, $minutes]);
    return (int) $st->fetchColumn();
}

/** The groups this phone can open: only active groups whose portal setting is not off. */
function my_groups(string $phone): array
{
    $st = portal_db()->prepare("SELECT d.tenant_id, d.user_id, d.name, d.role, t.subdomain, t.name AS group_name
                                  FROM portal_directory d JOIN tenants t ON t.id = d.tenant_id
                                 WHERE d.phone = ? AND t.status = 'active' AND t.portal <> 'off'
                              ORDER BY t.name");
    $st->execute([$phone]);
    return $st->fetchAll();
}

function account_by_phone(string $phone): ?array
{
    $st = portal_db()->prepare('SELECT * FROM portal_accounts WHERE phone = ?');
    $st->execute([$phone]);
    return $st->fetch() ?: null;
}

/**
 * Send an SMS code. Returns null when sent, or a message for the person.
 * BJP pays for these (the group's SMS bundle is not touched).
 */
function send_code(string $phone, string $purpose): ?string
{
    $db = portal_db();
    $c = $db->prepare("SELECT
            SUM(created_at > (NOW() - INTERVAL 1 HOUR)) AS h,
            SUM(created_at > (NOW() - INTERVAL 1 DAY)) AS d,
            TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS since
          FROM portal_codes WHERE phone = ?");
    $c->execute([$phone]);
    $r = $c->fetch();
    $ip = $db->prepare('SELECT COUNT(*) FROM portal_codes WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
    $ip->execute([client_ip()]);
    $why = vk_portal_code_limits((int) $r['h'], (int) $r['d'], (int) $ip->fetchColumn(), $r['since'] === null ? null : (int) $r['since']);
    if ($why !== null) {
        audit($phone, 'code_limited', $why);
        return $why === 'wait'
            ? t('Subiri dakika moja kabla ya kuomba namba nyingine.', 'Please wait a minute before asking for another code.')
            : t('Umeomba namba nyingi mno. Jaribu tena baadaye.', 'Too many codes requested. Please try again later.');
    }

    $code = vk_portal_new_code();
    // Earlier codes for the same purpose stop working.
    $db->prepare("UPDATE portal_codes SET used_at = NOW() WHERE phone = ? AND purpose = ? AND used_at IS NULL")->execute([$phone, $purpose]);
    $db->prepare('INSERT INTO portal_codes (phone, purpose, code_hash, expires_at, ip) VALUES (?, ?, ?, NOW() + INTERVAL 10 MINUTE, ?)')
       ->execute([$phone, $purpose, password_hash($code, PASSWORD_DEFAULT), client_ip()]);
    $codeId = (int) $db->lastInsertId();

    $conf = portal_config();
    if (!empty($conf['dev_log_codes'])) { // local testing only
        error_log("Vikundi portal DEV code for $phone: $code");
        audit($phone, 'code_sent', "$purpose (dev log)");
        return null;
    }
    $token = (string) (vk_sms_account()['token'] ?? '');
    $sender = (string) ($conf['sms_sender'] ?? '');
    if ($token === '' || $sender === '') {
        $db->prepare('UPDATE portal_codes SET used_at = NOW() WHERE id = ?')->execute([$codeId]);
        audit($phone, 'code_failed', 'sms not configured');
        return t('Huduma ya SMS haipatikani kwa sasa. Jaribu tena baadaye.', 'SMS is not available right now. Please try again later.');
    }
    [$res, $err] = vk_nextsms_send($token, $sender, [$phone], vk_portal_code_sms($code, $purpose), 'portal-' . $codeId, !empty($conf['sms_test']));
    $ok = $err === null && !empty($res) && (reset($res)['ok'] ?? false);
    if (!$ok) {
        $db->prepare('UPDATE portal_codes SET used_at = NOW() WHERE id = ?')->execute([$codeId]);
        audit($phone, 'code_failed', 'sms: ' . ($err ?? (reset($res)['error'] ?? 'refused')));
        return t('SMS haikuweza kutumwa. Jaribu tena baadaye.', 'The SMS could not be sent. Please try again later.');
    }
    audit($phone, 'code_sent', $purpose . (!empty($conf['sms_test']) ? ' (test endpoint)' : ''));
    return null;
}

/** Check a code. Returns null when right (and uses it up), or a message. */
function check_code(string $phone, string $purpose, string $code): ?string
{
    $db = portal_db();
    $st = $db->prepare("SELECT * FROM portal_codes WHERE phone = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()
                        ORDER BY id DESC LIMIT 1");
    $st->execute([$phone, $purpose]);
    $row = $st->fetch();
    if (!$row || (int) $row['attempts'] >= 5) {
        audit($phone, 'code_wrong', 'expired or no code');
        return t('Namba imeisha muda. Omba namba mpya.', 'The code has expired. Ask for a new one.');
    }
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || !password_verify($code, $row['code_hash'])) {
        $db->prepare('UPDATE portal_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        audit($phone, 'code_wrong', 'attempt ' . ((int) $row['attempts'] + 1));
        return t('Namba si sahihi. Angalia SMS ujaribu tena.', 'That code is not right. Check the SMS and try again.');
    }
    $used = $db->prepare('UPDATE portal_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
    $used->execute([$row['id']]);
    if ($used->rowCount() !== 1) {
        return t('Namba imeisha muda. Omba namba mpya.', 'The code has expired. Ask for a new one.');
    }
    audit($phone, 'code_ok', $purpose);
    return null;
}

/** Set (or reset) the phone's portal password; returns the account id. */
function save_password(string $phone, string $password): int
{
    $db = portal_db();
    $db->prepare('INSERT INTO portal_accounts (phone, password_hash) VALUES (?, ?)
                  ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), failed_attempts = 0, locked_until = NULL, password_set_at = NOW()')
       ->execute([$phone, password_hash($password, PASSWORD_DEFAULT)]);
    $acc = account_by_phone($phone);
    audit($phone, 'password_set');
    return (int) $acc['id'];
}

/** Check a password. Returns [account id, null] or [null, message]. Handles the lockout. */
function check_password(string $phone, string $password): array
{
    $db = portal_db();
    $acc = account_by_phone($phone);
    if (!$acc) {
        return [null, t('Akaunti haijapatikana.', 'Account not found.')];
    }
    if (!empty($acc['locked_until']) && strtotime($acc['locked_until']) > time()) {
        audit($phone, 'login_locked');
        $min = max(1, (int) ceil((strtotime($acc['locked_until']) - time()) / 60));
        return [null, t("Akaunti imefungwa kwa muda kwa sababu ya majaribio mengi. Jaribu tena baada ya dakika $min, au tumia \"Umesahau nenosiri?\".",
                        "Too many wrong tries: the account is locked for $min more minute(s). Try later, or use \"Forgot password?\".")];
    }
    if (!password_verify($password, $acc['password_hash'])) {
        [$n, $until] = vk_portal_after_failed_login((int) $acc['failed_attempts'], time());
        $db->prepare('UPDATE portal_accounts SET failed_attempts = ?, locked_until = ? WHERE id = ?')
           ->execute([$n, $until === null ? null : date('Y-m-d H:i:s', $until), $acc['id']]);
        audit($phone, 'login_failed', $until ? 'locked 15 min' : "attempt $n");
        return [null, $until
            ? t('Nenosiri si sahihi. Akaunti imefungwa kwa dakika 15.', 'Wrong password. The account is locked for 15 minutes.')
            : t('Nenosiri si sahihi.', 'Wrong password.')];
    }
    if (password_needs_rehash($acc['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE portal_accounts SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $acc['id']]);
    }
    $db->prepare('UPDATE portal_accounts SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW(), last_login_ip = ? WHERE id = ?')
       ->execute([client_ip(), $acc['id']]);
    audit($phone, 'login');
    return [(int) $acc['id'], null];
}

/** The portal's private key (base64), or ''. */
function private_key(): string
{
    $file = (string) (portal_config()['private_key_file'] ?? '/etc/vikundi/portal_private.php');
    $conf = is_readable($file) ? require $file : null;
    return is_array($conf) ? (string) ($conf['private_key'] ?? '') : '';
}

/** Where a group's one-click login lives. */
function group_sso_url(string $subdomain, string $ticket): string
{
    $fmt = (string) (portal_config()['group_url'] ?? '');
    $base = $fmt !== '' ? sprintf($fmt, $subdomain) : 'https://' . $subdomain . '.' . portal_config()['base_domain'] . '/';
    return rtrim($base, '/') . '/sso?t=' . rawurlencode($ticket);
}
