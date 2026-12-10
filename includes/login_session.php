<?php
/**
 * includes/login_session.php — what a successful login does, in one place, so the
 * login form (actions/login.php) and the portal's one-click login (sso.php) can
 * never drift apart: new session id, the session fields, last_login, the audit
 * line, permissions. Returns where to send the person.
 *
 * The caller has already checked the person may log in (password or ticket, and
 * an account status that is allowed in).
 */

if (!function_exists('vk_login_establish')) {
    function vk_login_establish(PDO $pdo, array $user, string $via = 'password'): string
    {
        require_once __DIR__ . '/../core/permissions.php';
        require_once __DIR__ . '/session_guard.php';
        require_once __DIR__ . '/activity_logger.php';

        // Audit SEC-009: issue a NEW session ID at the moment of privilege
        // escalation. Without this the ID the browser held before
        // authenticating is the ID it holds after, so anyone who could plant
        // a PHPSESSID on the victim's browser is logged in as them once they
        // sign in. Must precede the first $_SESSION write.
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['role_id'] = $user['role_id'] ?? 0;
        $_SESSION['role'] = $user['role_name'] ?? $user['user_role'] ?? 'user';
        $_SESSION['user_role'] = $user['user_role'] ?? 'user';
        $_SESSION['preferred_language'] = $user['preferred_language'] ?? 'en';
        $_SESSION['username'] = $user['username'];
        // SEC-009: stamps for the idle and absolute bounds (includes/session_guard.php).
        $_SESSION['login_time'] = time();
        $_SESSION['last_activity'] = time();
        if ($via === 'portal') {
            $_SESSION['via_portal'] = true; // for the "Badili kikundi" button
        }

        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')->execute([$user['user_id']]);

        $fullname = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'];
        logLogin((int) $user['user_id'], $fullname . ($via === 'portal' ? ' (Vikundi portal)' : ''));

        if (function_exists('loadUserPermissions')) {
            loadUserPermissions($_SESSION['role_id']);
        }

        // Members to their personal home, leadership to the dashboard.
        return function_exists('getLandingPage') ? getLandingPage() : 'dashboard';
    }
}
