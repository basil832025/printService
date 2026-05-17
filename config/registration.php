<?php

return [
    'admin_email' => env('REGISTRATION_APPROVAL_ADMIN_EMAIL', '1245640@gmail.com'),
    'code_ttl_minutes' => (int) env('REGISTRATION_APPROVAL_CODE_TTL_MINUTES', 30),
    'daily_ip_limit' => (int) env('REGISTRATION_APPROVAL_DAILY_IP_LIMIT', 3),
];
