<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

it('does not return the database error details on the public health check', function () {
    config(['database.connections.health_broken' => [
        'driver' => 'sqlite',
        'database' => '/srv/acme-prod/storage/private/app.sqlite',
        'prefix' => '',
    ]]);
    $default = config('database.default');
    config(['database.default' => 'health_broken']);

    Log::shouldReceive('channel')->andReturnSelf();
    Log::shouldReceive('error')->once()->withArgs(
        fn (string $message): bool => str_contains($message, '/srv/acme-prod/storage/private/app.sqlite')
    );

    try {
        $response = $this->getJson('/autobuilder/health/detailed');
    } finally {
        config(['database.default' => $default]);
        DB::purge('health_broken');
    }

    $response->assertStatus(503);
    expect($response->json('checks.database'))->toBe(['status' => 'error', 'message' => 'Database connection failed'])
        ->and($response->getContent())->not->toContain('acme-prod');
});
