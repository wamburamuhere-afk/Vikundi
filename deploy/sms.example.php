<?php
// /etc/vikundi/sms.php — BJP's NextSMS account (includes/sms_platform.php). Server only:
// never in git, never in a group's database. Same owner and mode as /etc/vikundi/control.php.
return [
    'token'       => 'PASTE-THE-NEXTSMS-API-TOKEN',  // NextSMS: Customer Profile → Customization → API Keys
    'low_balance' => 20000,                          // TSh: email the alert address below this
];
