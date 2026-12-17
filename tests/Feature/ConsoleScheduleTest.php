<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('console scheduler registers every affiliate network maintenance command', function (): void {
    $exitCode = Artisan::call('schedule:list');
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('affiliate-network:lock-matured')
        ->and($output)->toContain('affiliate-network:archive-expired')
        ->and($output)->toContain('affiliate-network:reconcile')
        ->and($output)->toContain('affiliate-network:generate-statements')
        ->and($output)->toContain('affiliate-network:funding-alerts')
        ->and($output)->toContain('affiliate-network:integration-health');
});
