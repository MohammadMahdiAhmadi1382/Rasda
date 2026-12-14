<?php
return [
    'enabled' => env('RASDA_ENABLED', true),
    // با احراز هویت Velox هماهنگ کنید
    'admin_middleware' => ['api', 'auth:sanctum'],
    'tenant_attribute' => 'tenant_id',
    'timezone' => 'Asia/Tehran',
];
