<?php
/**
 * includes/portal.php — one login for all groups (the central portal), the part
 * shared by the portal, the groups and the workers.
 *
 * Design (confirmed by UKUU's boss 2026-12-10, see docs/PORTAL.md):
 *   - vikundi_control.portal_directory says, per phone number, which groups that
 *     person is in (tenant + user_id + name + role, nothing else). bin/portal_sync.php
 *     fills it from every group, reading each group with its own login and writing
 *     the registry as the provisioner: groups never get rights on the registry.
 *   - A phone used by more than one active login IN THE SAME GROUP is left out for
 *     that group (shared phones in UKUU): those people keep the group's own login.
 *   - The portal opens a group with a TICKET: a short (≤ 2 minutes), single-use,
 *     signed message naming one person and one group. The portal signs it with an
 *     Ed25519 private key; groups hold only the public key (/etc/vikundi/portal.php),
 *     so no group's code can make a ticket for another group. The group checks it
 *     at /sso (sso.php), remembers its id so it works once, and logs the person in
 *     exactly like the login form does.
 *
 * Pure helpers first (unit tested without a database or server files).
 */

if (!function_exists('vk_portal_phone')) {
    /**
     * A phone number in the one form the directory uses: 2557XXXXXXXX or 2556XXXXXXXX
     * (Tanzanian mobile, 12 digits). '' when it is not a usable mobile number.
     */
    function vk_portal_phone($raw): string
    {
        $p = preg_replace('/\D/', '', (string) $raw);
        if ($p === '') {
            return '';
        }
        if (str_starts_with($p, '0') && strlen($p) === 10) {
            $p = '255' . substr($p, 1);
        } elseif (strlen($p) === 9) {
            $p = '255' . $p;
        }
        return preg_match('/^255[67]\d{8}$/', $p) ? $p : '';
    }
}

if (!function_exists('vk_portal_directory_rows')) {
    /**
     * One group's directory rows from its active logins.
     *
     * @param array $users rows: user_id, phone, name, role
     * @return array{0: array, 1: array} [rows sorted by phone: ['phone','user_id','name','role'],
     *                                    phones left out because several logins share them]
     */
    function vk_portal_directory_rows(array $users): array
    {
        $byPhone = [];
        foreach ($users as $u) {
            $phone = vk_portal_phone($u['phone'] ?? '');
            if ($phone === '' || (int) ($u['user_id'] ?? 0) <= 0) {
                continue;
            }
            $byPhone['p' . $phone][(int) $u['user_id']] = $u; // 'p': keep the key a string
        }
        $rows = [];
        $shared = [];
        ksort($byPhone);
        foreach ($byPhone as $key => $list) {
            $phone = substr($key, 1);
            if (count($list) > 1) {
                $shared[] = (string) $phone;
                continue;
            }
            $u = reset($list);
            $rows[] = [
                'phone'   => (string) $phone,
                'user_id' => (int) $u['user_id'],
                'name'    => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($u['name'] ?? ''))), 0, 150),
                'role'    => mb_substr(trim((string) ($u['role'] ?? '')), 0, 60),
            ];
        }
        sort($shared);
        return [$rows, $shared];
    }
}

// ── tickets ─────────────────────────────────────────────────────────────────

if (!function_exists('vk_portal_ticket_max_age')) {
    /** The longest a ticket may live, in seconds. The portal issues 60. */
    function vk_portal_ticket_max_age(): int
    {
        return 120;
    }
}

if (!function_exists('vk_portal_b64url')) {
    function vk_portal_b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}

if (!function_exists('vk_portal_b64url_decode')) {
    function vk_portal_b64url_decode(string $s): ?string
    {
        if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $s)) {
            return null;
        }
        $bin = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $bin === false ? null : $bin;
    }
}

if (!function_exists('vk_portal_keypair')) {
    /** A new signing key pair, base64: ['public' => ..., 'private' => ...]. */
    function vk_portal_keypair(): array
    {
        $kp = sodium_crypto_sign_keypair();
        return [
            'public'  => base64_encode(sodium_crypto_sign_publickey($kp)),
            'private' => base64_encode(sodium_crypto_sign_secretkey($kp)),
        ];
    }
}

if (!function_exists('vk_portal_ticket_make')) {
    /**
     * A ticket for one person into one group.
     *
     * @param string $aud    the group's subdomain
     * @param int    $userId the person's users.user_id in that group
     * @param string $phone  their phone (vk_portal_phone form); the group checks it still matches
     * @param string $privateKey base64 Ed25519 secret key
     */
    function vk_portal_ticket_make(string $aud, int $userId, string $phone, string $privateKey, ?int $now = null, int $ttl = 60): string
    {
        $now ??= time();
        $claims = [
            'v'   => 1,
            'aud' => $aud,
            'uid' => $userId,
            'ph'  => $phone,
            'iat' => $now,
            'exp' => $now + max(1, min($ttl, vk_portal_ticket_max_age())),
            'jti' => bin2hex(random_bytes(16)),
        ];
        $body = vk_portal_b64url(json_encode($claims, JSON_UNESCAPED_SLASHES));
        $sig = sodium_crypto_sign_detached($body, base64_decode($privateKey, true) ?: '');
        return $body . '.' . vk_portal_b64url($sig);
    }
}

if (!function_exists('vk_portal_ticket_read')) {
    /**
     * Check a ticket for THIS group. Does not check single use (the caller records
     * the jti) nor the user (the caller loads them).
     *
     * @return array{0: ?array, 1: ?string} [claims, null] or [null, reason]
     *         reason: 'format' | 'signature' | 'group' | 'expired' | 'too_long' | 'future'
     */
    function vk_portal_ticket_read(string $ticket, string $publicKey, string $aud, ?int $now = null): array
    {
        $now ??= time();
        if (strlen($ticket) > 1024 || substr_count($ticket, '.') !== 1) {
            return [null, 'format'];
        }
        [$body, $sig64] = explode('.', $ticket, 2);
        $sig = vk_portal_b64url_decode($sig64);
        $json = vk_portal_b64url_decode($body);
        $pub = base64_decode($publicKey, true);
        if ($sig === null || $json === null || $pub === false
            || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return [null, 'format'];
        }
        if (!sodium_crypto_sign_verify_detached($sig, $body, $pub)) {
            return [null, 'signature'];
        }
        $c = json_decode($json, true);
        if (!is_array($c) || ($c['v'] ?? null) !== 1
            || !is_string($c['aud'] ?? null) || !is_int($c['uid'] ?? null) || $c['uid'] <= 0
            || !is_string($c['ph'] ?? null) || !is_int($c['iat'] ?? null) || !is_int($c['exp'] ?? null)
            || !is_string($c['jti'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $c['jti'])) {
            return [null, 'format'];
        }
        if (!hash_equals($c['aud'], $aud)) {
            return [null, 'group'];
        }
        if ($c['exp'] - $c['iat'] > vk_portal_ticket_max_age()) {
            return [null, 'too_long'];
        }
        if ($c['iat'] > $now + 30) {
            return [null, 'future'];
        }
        if ($c['exp'] < $now) {
            return [null, 'expired'];
        }
        return [$c, null];
    }
}

if (!function_exists('vk_portal_sso_message')) {
    /** What the person sees when a ticket is refused (never the technical reason). */
    function vk_portal_sso_message(string $reason, bool $is_sw = true): string
    {
        if ($reason === 'expired' || $reason === 'used') {
            return $is_sw ? 'Kiungo hiki kimeisha muda au kimeshatumika. Rudi kwenye ukurasa wa Vikundi Vyangu ujaribu tena.'
                          : 'This link has expired or was already used. Go back to My Groups and try again.';
        }
        if ($reason === 'account') {
            return $is_sw ? 'Akaunti yako kwenye kikundi hiki haiko hai. Wasiliana na viongozi wa kikundi.'
                          : 'Your account in this group is not active. Please contact the group leaders.';
        }
        return $is_sw ? 'Hatukuweza kukuingiza. Tafadhali ingia kwa jina la mtumiaji na nenosiri.'
                      : 'We could not sign you in. Please log in with your username and password.';
    }
}

// ── server files ────────────────────────────────────────────────────────────

if (!function_exists('vk_portal_public_key')) {
    /**
     * The portal's public key (base64) from /etc/vikundi/portal.php
     * (VIKUNDI_PORTAL_CONFIG overrides the path). '' when not set up: /sso then refuses.
     */
    function vk_portal_public_key(): string
    {
        $file = getenv('VIKUNDI_PORTAL_CONFIG') ?: '/etc/vikundi/portal.php';
        $conf = is_readable($file) ? require $file : null;
        $key = is_array($conf) ? (string) ($conf['public_key'] ?? '') : '';
        $bin = base64_decode($key, true);
        return ($bin !== false && strlen($bin) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) ? $key : '';
    }
}

// ── group side: single use ──────────────────────────────────────────────────

if (!function_exists('vk_portal_ensure_used_table')) {
    /** The group's record of tickets already used (database/add_portal_sso.php). */
    function vk_portal_ensure_used_table(PDO $pdo): bool
    {
        $st = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'portal_sso_used'");
        if ((int) $st->fetchColumn() > 0) {
            return false;
        }
        $pdo->exec("CREATE TABLE portal_sso_used (
            jti      CHAR(32) NOT NULL PRIMARY KEY,
            user_id  INT      NOT NULL,
            used_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ip       VARCHAR(45) NULL,
            KEY idx_used_at (used_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return true;
    }
}

if (!function_exists('vk_portal_claim_jti')) {
    /** Record a ticket as used. False when it was used before (or cannot be recorded). */
    function vk_portal_claim_jti(PDO $pdo, string $jti, int $userId, ?string $ip): bool
    {
        try {
            $pdo->prepare('INSERT INTO portal_sso_used (jti, user_id, ip) VALUES (?, ?, ?)')->execute([$jti, $userId, $ip]);
            // Old rows are useless once their tickets expired; keep a week for the audit.
            $pdo->exec('DELETE FROM portal_sso_used WHERE used_at < (NOW() - INTERVAL 7 DAY)');
            return true;
        } catch (PDOException $e) {
            return false; // duplicate key (used before), or table missing: refuse either way
        }
    }
}
