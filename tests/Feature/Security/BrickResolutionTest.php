<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\Bricks\Action;
use Grazulex\AutoBuilder\BuiltIn\Actions\CallWebhook;
use Grazulex\AutoBuilder\BuiltIn\Actions\SetVariable;
use Grazulex\AutoBuilder\BuiltIn\Triggers\OnManualTrigger;
use Grazulex\AutoBuilder\Exceptions\BrickException;
use Grazulex\AutoBuilder\Flow\FlowRunner;
use Grazulex\AutoBuilder\Models\Flow;
use Grazulex\AutoBuilder\Registry\BrickRegistry;
use Grazulex\AutoBuilder\Trigger\TriggerManager;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Http;

class BrickResolutionGadget
{
    public static int $constructed = 0;

    public function __construct(array $config = [])
    {
        self::$constructed++;
    }
}

function brickResolutionFlow(string $actionClass, array $config = []): Flow
{
    return Flow::create([
        'name' => 'Brick resolution',
        'nodes' => [
            ['id' => 't', 'type' => 'trigger', 'position' => ['x' => 0, 'y' => 0], 'data' => ['brick' => OnManualTrigger::class, 'config' => []]],
            ['id' => 'a', 'type' => 'action', 'position' => ['x' => 0, 'y' => 0], 'data' => ['brick' => $actionClass, 'config' => $config]],
        ],
        'edges' => [['id' => 'e', 'source' => 't', 'target' => 'a']],
    ]);
}

beforeEach(function () {
    BrickResolutionGadget::$constructed = 0;
    $this->registry = new BrickRegistry(app());
});

it('refuses to resolve a class that is not a brick', function () {
    expect(fn () => $this->registry->resolve(BrickResolutionGadget::class))
        ->toThrow(BrickException::class, 'Class is not a brick');

    expect(BrickResolutionGadget::$constructed)->toBe(0);
});

it('refuses to resolve an abstract brick', function () {
    expect(fn () => $this->registry->resolve(Action::class))
        ->toThrow(BrickException::class, 'Class is not a brick');
});

it('refuses to resolve a disabled brick, whatever the case or leading backslash', function (string $class) {
    config(['autobuilder.built_in.disabled' => [CallWebhook::class]]);

    expect(fn () => $this->registry->resolve($class))
        ->toThrow(BrickException::class, 'Brick is disabled');
})->with([
    'exact' => CallWebhook::class,
    'lower case' => strtolower(CallWebhook::class),
    'leading backslash' => '\\'.CallWebhook::class,
]);

it('matches disabled entries written with a leading backslash or another case', function () {
    config(['autobuilder.built_in.disabled' => ['\\'.strtoupper(CallWebhook::class)]]);

    expect($this->registry->isDisabled(CallWebhook::class))->toBeTrue()
        ->and($this->registry->isDisabled(SetVariable::class))->toBeFalse();
});

it('still resolves enabled bricks with their config', function () {
    $brick = $this->registry->resolve(SetVariable::class, ['variable_name' => 'x']);

    expect($brick)->toBeInstanceOf(SetVariable::class)
        ->and($brick->getConfig())->toBe(['variable_name' => 'x']);
});

it('does not register a disabled brick on discovery', function () {
    config(['autobuilder.built_in.disabled' => [strtolower(CallWebhook::class)]]);

    $this->registry->discover();

    expect($this->registry->has(CallWebhook::class))->toBeFalse()
        ->and($this->registry->has(SetVariable::class))->toBeTrue();
});

it('fails a run that uses a disabled brick without calling it', function () {
    config(['autobuilder.built_in.disabled' => [CallWebhook::class]]);
    Http::fake();

    $flow = brickResolutionFlow(strtolower(CallWebhook::class), ['url' => 'http://internal.example/ping', 'method' => 'GET']);

    $result = app(FlowRunner::class)->run($flow);

    expect($result->status)->toBe('failed')
        ->and($result->error?->getMessage())->toContain('Brick is disabled');
    Http::assertNothingSent();
});

it('fails a run that uses a class which is not a brick without instantiating it', function () {
    $flow = brickResolutionFlow(BrickResolutionGadget::class);

    $result = app(FlowRunner::class)->run($flow);

    expect($result->status)->toBe('failed')
        ->and(BrickResolutionGadget::$constructed)->toBe(0);
});

it('does not register a trigger whose class is not a brick', function () {
    $flow = Flow::create([
        'name' => 'Gadget trigger',
        'nodes' => [['id' => 't', 'type' => 'trigger', 'position' => ['x' => 0, 'y' => 0], 'data' => ['brick' => BrickResolutionGadget::class, 'config' => []]]],
        'edges' => [],
    ]);

    app(TriggerManager::class)->registerFlow($flow);

    expect(BrickResolutionGadget::$constructed)->toBe(0);
});

it('answers 404 on the schema endpoint for classes that are not enabled bricks', function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    config(['autobuilder.authorization.gate' => null]);
    config(['autobuilder.built_in.disabled' => [CallWebhook::class]]);
    $user = new GenericUser(['id' => 1]);

    $this->actingAs($user)->getJson('/autobuilder/api/bricks/'.BrickResolutionGadget::class.'/schema')->assertNotFound();
    $this->actingAs($user)->getJson('/autobuilder/api/bricks/'.rawurlencode(CallWebhook::class).'/schema')->assertNotFound();
    $this->actingAs($user)->getJson('/autobuilder/api/bricks/'.rawurlencode(SetVariable::class).'/schema')->assertOk();

    expect(BrickResolutionGadget::$constructed)->toBe(0);
});
