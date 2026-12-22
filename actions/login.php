<?php
// ajax/login.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('ROOT_DIR')) {
    require_once __DIR__ . '/../roots.php'; 
}
if (!isset($pdo)) {
    require_once __DIR__ . '/../includes/config.php';
}

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') { 
    // As text: a bot posting username[]=x or password[]=x gets "please enter
    // both…" below instead of a TypeError (Sentry, 2026-12-21).
    require_once __DIR__ . '/../includes/request_input.php';
    $login_input = trim(vk_input_str($_POST['username'] ?? null));
    $password = vk_input_str($_POST['password'] ?? null);
    
    if (empty($login_input) || empty($password)) {
        $response['message'] = 'Please enter both your email/username and password.';
        echo json_encode($response);
        exit;
    }

    // Security audit trail: record failed/blocked sign-in attempts (never the password).
    require_once __DIR__ . '/../includes/activity_logger.php';

    // Fetch user from database - check both username and email
    $stmt = $pdo->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND status != 'deleted'");
    $stmt->execute([$login_input, $login_input]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
	


    if ($user) {
        if (password_verify($password, $user['password'])) {
            // Check specific restricted statuses. Credentials were correct but the
            // account is blocked — still a notable security event, so record it.
            if (in_array($user['status'], ['pending', 'rejected', 'inactive', 'suspended'], true)) {
                logFailedLogin($login_input, 'account ' . $user['status'], (int) $user['user_id']);
            }
            if ($user['status'] === 'pending') {
                $response['message'] = 'Your account is pending approval by the Admin. Please wait for further instructions.';
                echo json_encode($response);
                exit;
            }
            if ($user['status'] === 'rejected') {
                $response['message'] = 'Your membership application has been rejected.';
                echo json_encode($response);
                exit;
            }
            if ($user['status'] === 'inactive' || $user['status'] === 'suspended') {
                $response['message'] = 'Your account is currently disabled. Please contact the Admin.';
                echo json_encode($response);
                exit;
            }
            
            // Success: the same session setup as the portal's one-click login.
            require_once __DIR__ . '/../includes/login_session.php';
            $response['success'] = true;
            $response['redirect'] = vk_login_establish($pdo, $user, 'password');
        } else {
            // Found user but wrong password
            logFailedLogin($login_input, 'wrong password', (int) $user['user_id']);
            $response['message'] = 'Incorrect password. Please try again.';
        }
    } else {
        // User not found at all
        logFailedLogin($login_input, 'account not found', 0);
        $response['message'] = 'User account not found or email/username is incorrect.';
    }
}

echo json_encode($response);
?>