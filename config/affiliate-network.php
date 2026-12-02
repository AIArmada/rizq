<?php

declare(strict_types=1);

return [
    'owner' => [
        'enabled' => env('AFFILIATE_NETWORK_OWNER_ENABLED', false),
        'include_global' => env('AFFILIATE_NETWORK_OWNER_INCLUDE_GLOBAL', false),
        'auto_assign_on_create' => env('AFFILIATE_NETWORK_OWNER_AUTO_ASSIGN_ON_CREATE'),
    ],
];
