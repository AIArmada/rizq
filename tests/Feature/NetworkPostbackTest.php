<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// Endpoint behavior (auth, scoping, idempotency) is covered by the package
// suite (ReportNetworkConversionTest). This only proves the app exposes the
// package route: an unauthorized — not missing — route answers 401.
test('merchant postback route is exposed', function (): void {
    $this->postJson('/api/affiliate-network/conversions', [
        'site' => 'nowhere.example',
        'link_code' => 'nope',
        'external_reference' => 'X-1',
        'revenue_minor' => 100,
    ], ['Authorization' => 'Bearer wrong'])
        ->assertUnauthorized();
});
