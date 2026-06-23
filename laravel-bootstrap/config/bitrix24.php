<?php

declare(strict_types=1);

return [
    'client_id' => env('BITRIX24_CLIENT_ID'),
    'client_secret' => env('BITRIX24_CLIENT_SECRET'),
    'default_auth_user_id' => (int) env('BITRIX24_AUTH_USER_ID', 1),
    'scope' => array_filter(array_map('trim', explode(',', (string) env('BITRIX24_SCOPE', 'crm,bizproc')))),
    'auto_register_robot' => filter_var(env('BITRIX24_AUTO_REGISTER_ROBOT', true), FILTER_VALIDATE_BOOL),
    'auto_register_activity' => filter_var(env('BITRIX24_AUTO_REGISTER_ACTIVITY', false), FILTER_VALIDATE_BOOL),
    'default_robot_code' => env('BITRIX24_ROBOT_CODE', 'sipcaller_dispatch'),
    'default_activity_code' => env('BITRIX24_ACTIVITY_CODE', 'sipcaller_activity'),
];
