<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\Flow\FlowContext;
use Grazulex\AutoBuilder\Traits\RendersVariables;

class RendersHtmlTemplatesTestClass
{
    use RendersVariables;

    public function html(string $template, FlowContext $context): string
    {
        return $this->renderHtml($template, $context);
    }
}

beforeEach(function () {
    $this->renderer = new RendersHtmlTemplatesTestClass;
});

it('escapes variables', function () {
    $context = new FlowContext('f', ['name' => '<script>alert(1)</script>', 'attr' => '" onmouseover="x']);

    expect($this->renderer->html('<p title="{{ attr }}">Hello {{ name }}</p>', $context))
        ->toBe('<p title="&quot; onmouseover=&quot;x">Hello &lt;script&gt;alert(1)&lt;/script&gt;</p>');
});

it('escapes filtered values', function () {
    $context = new FlowContext('f', ['name' => '<b>x</b>']);

    expect($this->renderer->html('{{ name | upper }}', $context))->toBe('&lt;B&gt;X&lt;/B&gt;');
});

it('inserts values as is with the raw filter', function () {
    $context = new FlowContext('f', ['snippet' => '<strong>ok</strong>']);

    expect($this->renderer->html('<div>{{ snippet | raw }}</div>', $context))->toBe('<div><strong>ok</strong></div>');
});

it('renders scalars like render()', function () {
    $context = new FlowContext('f', ['n' => 3, 'f' => 1.5, 'yes' => true]);

    expect($this->renderer->html('{{ n }} {{ f }} {{ yes }} {{ missing }}', $context))->toBe('3 1.5 1 ');
});
