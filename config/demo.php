<?php

declare(strict_types=1);

return [
    'password' => env('RIZQ_DEMO_PASSWORD', 'password'),
    'allow_test_domains' => env('RIZQ_ALLOW_TEST_DOMAINS', false),
    'cellmaxx_url' => env('RIZQ_CELLMAXX_URL', 'https://cellmaxx.test'),
    'cellmaxx_token' => env('RIZQ_CELLMAXX_TOKEN'),
];
