<?php
return [
    'enabled' => env('RASDA_ENABLED', true),
    // با احراز هویت Velox هماهنگ کنید
    'admin_middleware' => ['api', 'auth:sanctum'],
    'panel_roles' => ['super_admin', 'admin', 'editor', 'viewer'],
    'timezone' => 'Asia/Tehran',
];
