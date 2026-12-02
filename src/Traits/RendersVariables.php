<?php

declare(strict_types=1);

namespace Grazulex\AutoBuilder\Traits;

use Carbon\Carbon;
use Grazulex\AutoBuilder\Flow\FlowContext;

trait RendersVariables
{
    /**
     * Render a template string with context variables
     */
    protected function render(string $template, FlowContext $context): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/',
            function ($matches) use ($context) {
                $expression = trim($matches[1]);

                // Support filters: {{ user.name | upper }}
                if (str_contains($expression, '|')) {
                    [$key, $filter] = array_map(trim(...), explode('|', $expression, 2));
                    $value = $context->get($key, '');

                    return $this->applyFilter($value, $filter);
                }

                return (string) $context->get($expression, '');
            },
            $template
        );
    }

    /**
     * Apply a filter to a value
     */
    protected function applyFilter(mixed $value, string $filter): mixed
    {
        return match ($filter) {
            'upper' => strtoupper((string) $value),
            'lower' => strtolower((string) $value),
            'ucfirst' => ucfirst((string) $value),
            'ucwords' => ucwords((string) $value),
            'trim' => trim((string) $value),
            'json' => json_encode($value),
            'date' => $this->formatDate($value, 'Y-m-d'),
            'datetime' => $this->formatDate($value, 'Y-m-d H:i:s'),
            'time' => $this->formatDate($value, 'H:i:s'),
            'count' => is_array($value) ? count($value) : strlen((string) $value),
            'first' => is_array($value) ? ($value[0] ?? '') : $value,
            'last' => is_array($value) ? (end($value) ?: '') : $value,
            'join' => is_array($value) ? implode(', ', $value) : $value,
            'keys' => is_array($value) ? array_keys($value) : [],
            'values' => is_array($value) ? array_values($value) : [],
            'reverse' => is_array($value) ? array_reverse($value) : strrev((string) $value),
            'sort' => is_array($value) ? tap($value, fn (&$v) => sort($v)) : $value,
            'unique' => is_array($value) ? array_unique($value) : $value,
            'default' => $value ?: '',
            'raw' => $value,
            default => $value,
        };
    }

    /**
     * Render a template whose result is HTML or XML
     *
     * Values are HTML-escaped, so data coming from a trigger cannot add markup
     * or scripts. Use the raw filter to insert a trusted value as is:
     * {{ snippet | raw }}
     */
    protected function renderHtml(string $template, FlowContext $context): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/',
            function (array $matches) use ($context): string {
                [$value, $filter] = $this->evaluateExpression(trim($matches[1]), $context);
                $string = $this->stringifyValue($value);

                return $filter === 'raw'
                    ? $string
                    : htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            },
            $template
        );
    }

    /**
     * Render a template whose result is a JSON document
     *
     * Values are encoded for the place they are inserted in, so data coming
     * from a trigger cannot add keys or break the document:
     * - inside a JSON string ("{{ name }}"), the value is escaped as string content;
     * - elsewhere, numbers, booleans and null are inserted as JSON literals, any
     *   other value as a JSON string, array or object.
     * The json filter ({{ order | json }}) and the raw filter insert the value
     * as is outside a JSON string.
     */
    protected function renderJson(string $template, FlowContext $context): string
    {
        $inString = false;
        $scanned = 0;

        return (string) preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/',
            function (array $matches) use ($template, $context, &$inString, &$scanned): string {
                [$placeholder, $offset] = $matches[0];

                $inString = $this->isInsideJsonString($template, $scanned, $offset, $inString);
                $scanned = $offset + strlen($placeholder);

                [$value, $filter] = $this->evaluateExpression(trim($matches[1][0]), $context);

                if ($filter === 'raw') {
                    return $this->stringifyValue($value);
                }

                if ($inString) {
                    return substr($this->encodeJson($this->stringifyValue($value)), 1, -1);
                }

                if ($filter === 'json') {
                    return $this->stringifyValue($value);
                }

                return $this->toJsonLiteral($value);
            },
            $template,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }

    /**
     * Resolve a configuration value that holds a JSON template
     *
     * A value made of a single variable ({{ payload }}) keeps returning that
     * variable as is; any other string is rendered with renderJson().
     */
    protected function resolveJsonTemplate(mixed $template, FlowContext $context): mixed
    {
        if (is_string($template) && preg_match('/^\{\{\s*[^{}]+?\s*\}\}$/', $template) !== 1) {
            return $this->renderJson($template, $context);
        }

        return $this->resolveValue($template, $context);
    }

    /**
     * Decode a JSON template into an array, after rendering its variables safely
     */
    protected function decodeJsonTemplate(mixed $template, FlowContext $context): array
    {
        $resolved = $this->resolveJsonTemplate($template, $context);

        if (is_array($resolved)) {
            return $resolved;
        }

        if (! is_string($resolved)) {
            return [];
        }

        $decoded = json_decode($resolved, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Evaluate a template expression, with its optional filter
     *
     * @return array{0: mixed, 1: ?string} The value and the filter name
     */
    protected function evaluateExpression(string $expression, FlowContext $context): array
    {
        if (str_contains($expression, '|')) {
            [$key, $filter] = array_map(trim(...), explode('|', $expression, 2));

            return [$this->applyFilter($context->get($key, ''), $filter), $filter];
        }

        return [$context->get($expression, ''), null];
    }

    /**
     * Convert a value to the string inserted in a template
     */
    protected function stringifyValue(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null => '',
            is_bool($value) => $value ? '1' : '',
            is_int($value), is_float($value) => (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => $this->encodeJson($value),
        };
    }

    /**
     * Encode a value as a JSON literal, for insertion outside a JSON string
     */
    protected function toJsonLiteral(mixed $value): string
    {
        if ($value instanceof \Stringable && ! $value instanceof \JsonSerializable) {
            $value = (string) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            // Keep numbers and JSON keywords unquoted, as before
            if (in_array($trimmed, ['true', 'false', 'null'], true)
                || preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/', $trimmed) === 1) {
                return $trimmed;
            }
        }

        return $this->encodeJson($value);
    }

    protected function encodeJson(mixed $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json === false ? 'null' : $json;
    }

    /**
     * Whether the position $to of a JSON template is inside a string literal,
     * scanning from $from where the state was $inString
     */
    protected function isInsideJsonString(string $template, int $from, int $to, bool $inString): bool
    {
        for ($i = $from; $i < $to; $i++) {
            $char = $template[$i];

            if ($inString && $char === '\\') {
                $i++;

                continue;
            }

            if ($char === '"') {
                $inString = ! $inString;
            }
        }

        return $inString;
    }

    /**
     * Format a date value
     */
    protected function formatDate(mixed $value, string $format): string
    {
        if ($value instanceof Carbon) {
            return $value->format($format);
        }

        if (is_string($value) || is_numeric($value)) {
            return Carbon::parse($value)->format($format);
        }

        return '';
    }

    /**
     * Resolve a value that may contain variables
     */
    protected function resolveValue(mixed $value, FlowContext $context): mixed
    {
        if (is_string($value)) {
            // Check if it's a simple variable reference
            if (preg_match('/^\{\{\s*(.+?)\s*\}\}$/', $value, $matches)) {
                return $context->get(trim($matches[1]));
            }

            // Otherwise render as template
            return $this->render($value, $context);
        }

        if (is_array($value)) {
            return array_map(fn ($v) => $this->resolveValue($v, $context), $value);
        }

        return $value;
    }

    /**
     * Resolve key-value pairs with variable support
     */
    protected function resolveKeyValue(array $data, FlowContext $context): array
    {
        $resolved = [];

        foreach ($data as $key => $value) {
            $resolvedKey = is_string($key) ? $this->render($key, $context) : $key;
            $resolved[$resolvedKey] = $this->resolveValue($value, $context);
        }

        return $resolved;
    }
}
