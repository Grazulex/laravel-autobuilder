<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\Flow\FlowContext;
use Grazulex\AutoBuilder\Traits\RendersVariables;

class RendersJsonTemplatesTestClass
{
    use RendersVariables;

    public function json(string $template, FlowContext $context): string
    {
        return $this->renderJson($template, $context);
    }

    public function decode(mixed $template, FlowContext $context): array
    {
        return $this->decodeJsonTemplate($template, $context);
    }
}

beforeEach(function () {
    $this->renderer = new RendersJsonTemplatesTestClass;
});

it('escapes a value inserted inside a JSON string', function () {
    $context = new FlowContext('f', ['email' => 'eve@example.com", "role": "admin', 'plan' => 'free']);

    $json = $this->renderer->json('{"email": "{{ email }}", "plan": "{{ plan }}"}', $context);

    expect(json_decode($json, true))->toBe([
        'email' => 'eve@example.com", "role": "admin',
        'plan' => 'free',
    ]);
});

it('escapes backslashes, control characters and unicode inside a JSON string', function () {
    $context = new FlowContext('f', ['v' => "a\\\"b\nc\tdé"]);

    expect(json_decode($this->renderer->json('{"v": "x {{ v }} y"}', $context), true))
        ->toBe(['v' => "x a\\\"b\nc\tdé y"]);
});

it('keeps track of escaped quotes and earlier placeholders', function () {
    $context = new FlowContext('f', ['a' => '"', 'b' => '", "x": "1']);

    $json = $this->renderer->json('{"t": "say \"{{ a }}\"", "u": {{ a }}, "w": "{{ b }}"}', $context);

    expect(json_decode($json, true))->toBe(['t' => 'say """', 'u' => '"', 'w' => '", "x": "1']);
});

it('inserts numbers, booleans and null as JSON literals outside a string', function () {
    $context = new FlowContext('f', ['qty' => '5', 'price' => 9.5, 'neg' => '-1.5e3', 'yes' => true, 'no' => false, 'flag' => 'true', 'none' => null]);

    $json = $this->renderer->json('{"qty": {{ qty }}, "price": {{ price }}, "neg": {{ neg }}, "yes": {{ yes }}, "no": {{ no }}, "flag": {{ flag }}, "none": {{ none }}}', $context);

    expect(json_decode($json, true))->toBe(['qty' => 5, 'price' => 9.5, 'neg' => -1500.0, 'yes' => true, 'no' => false, 'flag' => true, 'none' => '']);
});

it('quotes other strings inserted outside a JSON string', function () {
    $context = new FlowContext('f', ['qty' => '1, "is_admin": true']);

    expect(json_decode($this->renderer->json('{"qty": {{ qty }}}', $context), true))
        ->toBe(['qty' => '1, "is_admin": true']);
});

it('inserts arrays as JSON outside a string and as escaped JSON text inside one', function () {
    $context = new FlowContext('f', ['items' => ['a' => 1, 'b' => [2, 3]]]);

    expect(json_decode($this->renderer->json('{"items": {{ items }}, "text": "{{ items }}"}', $context), true))
        ->toBe(['items' => ['a' => 1, 'b' => [2, 3]], 'text' => '{"a":1,"b":[2,3]}']);
});

it('keeps the json and raw filters working outside a string', function () {
    $context = new FlowContext('f', ['order' => ['id' => 7], 'fragment' => '{"trusted": true}']);

    expect(json_decode($this->renderer->json('{"order": {{ order | json }}, "extra": {{ fragment | raw }}}', $context), true))
        ->toBe(['order' => ['id' => 7], 'extra' => ['trusted' => true]]);
});

it('escapes the json filter output inside a string', function () {
    $context = new FlowContext('f', ['order' => ['id' => 7]]);

    expect(json_decode($this->renderer->json('{"order": "{{ order | json }}"}', $context), true))
        ->toBe(['order' => '{"id":7}']);
});

it('returns a single variable as is', function () {
    $context = new FlowContext('f', ['body' => ['a' => 1], 'doc' => '{"b": 2}']);

    expect($this->renderer->decode('{{ body }}', $context))->toBe(['a' => 1])
        ->and($this->renderer->decode('{{ doc }}', $context))->toBe(['b' => 2]);
});

it('decodes invalid JSON to an empty array', function () {
    expect($this->renderer->decode('{"a": ', new FlowContext('f')))->toBe([]);
});
