<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// Endpoint behavior (auth, scoping, idempotency) is covered by the package
// suite. This proves the app exposes every merchant postback route and that
// they answer 401 — not 404 — for invalid tokens.
test('merchant postback routes are exposed and reject invalid tokens', function (): void {
    $this->postJson('/api/affiliate-network/conversions', [
        'site' => 'nowhere.example',
        'link_code' => 'nope',
        'external_reference' => 'X-1',
        'revenue_minor' => 100,
        'engine_touch_at' => null,
        'network_clicked_at' => now()->toIso8601String(),
    ], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

    $this->postJson('/api/affiliate-network/conversions/void', [
        'site' => 'nowhere.example',
        'link_code' => 'nope',
        'external_reference' => 'X-1',
        'reason' => null,
    ], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

    $this->postJson('/api/affiliate-network/conversions/adjust', [
        'site' => 'nowhere.example',
        'link_code' => 'nope',
        'external_reference' => 'X-1',
        'adjustment_reference' => 'A-1',
        'delta_revenue_minor' => 100,
    ], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

    $this->postJson('/api/affiliate-network/integration/test-events', [
        'site' => 'nowhere.example',
        'kind' => 'conversion',
        'external_reference' => 'TEST-ROUTE-1',
        'revenue_minor' => 10000,
        'commission_minor' => 1000,
        'currency' => 'MYR',
    ], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
});
