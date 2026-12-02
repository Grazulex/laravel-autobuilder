<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\BuiltIn\Triggers\OnManualTrigger;
use Grazulex\AutoBuilder\Models\Flow;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;

function accessGateFlow(): Flow
{
    return Flow::create([
        'name' => 'Gate flow',
        'nodes' => [[
            'id' => 'trigger',
            'type' => 'trigger',
            'position' => ['x' => 0, 'y' => 0],
            'data' => ['brick' => OnManualTrigger::class, 'config' => []],
        ]],
        'edges' => [],
    ]);
}

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    config(['autobuilder.authorization.gate' => 'access-autobuilder']);
    config(['autobuilder.authorization.super_admins' => []]);
});

it('keeps the API closed to authenticated users while the gate is not defined', function () {
    $flow = accessGateFlow();
    $user = new GenericUser(['id' => 42]);

    $this->actingAs($user)->getJson('/autobuilder/api/flows')->assertForbidden();
    $this->actingAs($user)->postJson('/autobuilder/api/flows', ['name' => 'x'])->assertForbidden();
    $this->actingAs($user)->postJson("/autobuilder/api/flows/{$flow->id}/test")->assertForbidden();
    $this->actingAs($user)->postJson('/autobuilder/api/flows/import', ['name' => 'x', 'nodes' => [], 'edges' => []])->assertForbidden();

    expect(Flow::count())->toBe(1);
});

it('keeps the dashboard closed to authenticated users while the gate is not defined', function () {
    $this->actingAs(new GenericUser(['id' => 42]))->get('/autobuilder')->assertForbidden();
});

it('opens the API to users the gate allows', function () {
    Gate::define('access-autobuilder', fn ($user): bool => $user->getAuthIdentifier() === 1);

    $this->actingAs(new GenericUser(['id' => 1]))->getJson('/autobuilder/api/flows')->assertOk();
    $this->actingAs(new GenericUser(['id' => 2]))->getJson('/autobuilder/api/flows')->assertForbidden();
});

it('opens the API to every authenticated user when the gate is set to null', function () {
    config(['autobuilder.authorization.gate' => null]);

    $this->actingAs(new GenericUser(['id' => 42]))->getJson('/autobuilder/api/flows')->assertOk();
});

it('opens the API to listed super admins while the gate is not defined', function () {
    config(['autobuilder.authorization.super_admins' => [7]]);

    $this->actingAs(new GenericUser(['id' => 7]))->getJson('/autobuilder/api/flows')->assertOk();
    $this->actingAs(new GenericUser(['id' => 8]))->getJson('/autobuilder/api/flows')->assertForbidden();
});

it('still requires authentication', function () {
    $this->getJson('/autobuilder/api/flows')->assertUnauthorized();
});
