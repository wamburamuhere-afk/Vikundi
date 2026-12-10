<?php
// /etc/vikundi/portal_site.php — the central portal's settings (portal/src/bootstrap.php).
// Server only, never in git. Owner root, group www-data, mode 0640.
return [
    'dsn'              => 'mysql:host=localhost;dbname=vikundi_control;charset=utf8mb4',
    'user'             => 'vikundi_portal',
    'password'         => 'PASTE-THE-vikundi_portal-PASSWORD',
    'base_domain'      => 'vikundi.bjptechnologies.co.tz',
    'sms_sender'       => 'PASTE-AN-APPROVED-SENDER-ID',   // exactly as NextSMS registered it
    'private_key_file' => '/etc/vikundi/portal_private.php',
    'sms_test'         => false,                            // true: NextSMS test endpoint, nothing sent
];
