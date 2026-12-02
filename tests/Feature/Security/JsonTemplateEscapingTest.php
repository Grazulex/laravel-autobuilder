<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\BuiltIn\Actions\CallWebhook;
use Grazulex\AutoBuilder\BuiltIn\Actions\SetVariable;
use Grazulex\AutoBuilder\BuiltIn\Triggers\OnWebhookReceived;
use Grazulex\AutoBuilder\Flow\FlowContext;
use Grazulex\AutoBuilder\Models\Flow;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

function jsonEscapingFlow(string $path, string $method, string $actionClass, array $config): Flow
{
    return Flow::create([
        'name' => "Template escaping {$path}",
        'active' => true,
        'nodes' => [
            ['id' => 't', 'type' => 'trigger', 'position' => ['x' => 0, 'y' => 0], 'data' => ['brick' => OnWebhookReceived::class, 'config' => ['path' => $path, 'method' => $method]]],
            ['id' => 'a', 'type' => 'action', 'position' => ['x' => 0, 'y' => 0], 'data' => ['brick' => $actionClass, 'config' => $config]],
        ],
        'edges' => [['id' => 'e', 'source' => 't', 'target' => 'a']],
    ]);
}

it('does not let a webhook caller add keys to a JSON request body', function () {
    Http::fake(['crm.example/*' => Http::response(['ok' => true], 201)]);

    jsonEscapingFlow('signup', 'POST', CallWebhook::class, [
        'url' => 'https://crm.example/api/contacts',
        'method' => 'POST',
        'body' => '{"email": "{{ body.email }}", "plan": "free"}',
    ]);

    $this->postJson('/autobuilder/webhook/signup', ['email' => 'eve@example.com", "role": "admin", "x": "'])->assertStatus(202);

    Http::assertSent(fn (HttpRequest $request): bool => $request->data() === [
        'email' => 'eve@example.com", "role": "admin", "x": "',
        'plan' => 'free',
    ]);
});

it('renders JSON variable values with encoded variables', function (string $type) {
    $brick = new SetVariable([
        'mode' => 'single',
        'variable_name' => 'contact',
        'value_type' => $type,
        'variable_value' => '{"email": "{{ email }}", "role": "user"}',
    ]);

    $context = $brick->handle(new FlowContext('f', ['email' => 'eve@example.com", "role": "admin", "x": "']));

    expect($context->get('contact'))->toBe(['email' => 'eve@example.com", "role": "admin", "x": "', 'role' => 'user']);
})->with(['json', 'auto']);
