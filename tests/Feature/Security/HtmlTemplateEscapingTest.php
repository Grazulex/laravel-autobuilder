<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\BuiltIn\Actions\SendMail;
use Grazulex\AutoBuilder\BuiltIn\Actions\WebhookAnswer;
use Grazulex\AutoBuilder\BuiltIn\Triggers\OnWebhookReceived;
use Grazulex\AutoBuilder\Models\Flow;

function htmlEscapingFlow(string $path, string $method, string $actionClass, array $config): Flow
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

it('escapes request data in an HTML webhook answer', function () {
    htmlEscapingFlow('hello', 'GET', WebhookAnswer::class, [
        'status_code' => 200,
        'content_type' => 'text/html',
        'response_body' => '<p>Hello {{ query.name }}</p>',
    ]);

    $response = $this->get('/autobuilder/webhook/hello?name='.urlencode('<script>alert(document.domain)</script>'));

    $response->assertOk();
    expect($response->getContent())->toBe('<p>Hello &lt;script&gt;alert(document.domain)&lt;/script&gt;</p>');
});

it('escapes an HTML webhook answer made of a single variable', function () {
    htmlEscapingFlow('echo', 'GET', WebhookAnswer::class, [
        'status_code' => 200,
        'content_type' => 'text/html; charset=utf-8',
        'response_body' => '{{ query.name }}',
    ]);

    $this->get('/autobuilder/webhook/echo?name='.urlencode('<img src=x onerror=alert(1)>'))
        ->assertOk()
        ->assertContent('&lt;img src=x onerror=alert(1)&gt;');
});

it('encodes request data in a JSON webhook answer', function () {
    htmlEscapingFlow('status', 'GET', WebhookAnswer::class, [
        'status_code' => 200,
        'content_type' => 'application/json',
        'response_body' => '{"hello": "{{ query.name }}", "ok": true}',
    ]);

    $response = $this->get('/autobuilder/webhook/status?name='.urlencode('x", "ok": false, "y": "'));

    expect(json_decode($response->getContent(), true))->toBe(['hello' => 'x", "ok": false, "y": "', 'ok' => true]);
});

it('keeps plain text webhook answers unchanged', function () {
    htmlEscapingFlow('plain', 'GET', WebhookAnswer::class, [
        'status_code' => 200,
        'content_type' => 'text/plain',
        'response_body' => 'Hello {{ query.name }}',
    ]);

    $this->get('/autobuilder/webhook/plain?name='.urlencode('<b>Ann</b>'))->assertContent('Hello <b>Ann</b>');
});

it('escapes webhook data in an HTML mail body but not in a plain text one', function (string $contentType, string $expected) {
    config(['mail.default' => 'array']);

    htmlEscapingFlow('contact', 'POST', SendMail::class, [
        'to' => 'support@example.com',
        'subject' => 'Contact form',
        'content_type' => $contentType,
        'body' => 'Message from {{ body.name }}',
    ]);

    $this->postJson('/autobuilder/webhook/contact', ['name' => '<a href="https://evil.example">x</a>'])->assertStatus(202);

    $message = app('mailer')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
    $body = $contentType === 'text' ? $message->getTextBody() : $message->getHtmlBody();

    expect($body)->toBe($expected);
})->with([
    'html' => ['html', 'Message from &lt;a href=&quot;https://evil.example&quot;&gt;x&lt;/a&gt;'],
    'markdown' => ['markdown', 'Message from &lt;a href=&quot;https://evil.example&quot;&gt;x&lt;/a&gt;'],
    'text' => ['text', 'Message from <a href="https://evil.example">x</a>'],
]);
