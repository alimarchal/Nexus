<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Exceptions\WorkflowException;
use Closure;

/**
 * Evaluates a transition condition: {"all"|"any": [clause|group, ...]} where a clause is {field, op, value}.
 * No condition (null or empty) always passes.
 */
final class ConditionEvaluator
{
    /** @var array<string, string> */
    public const OPERATORS = [
        '=' => 'is',
        '!=' => 'is not',
        'in' => 'is one of',
        'not_in' => 'is none of',
        '>' => 'is more than',
        '<' => 'is less than',
        'is_set' => 'is filled in',
        'is_not_set' => 'is empty',
    ];

    /**
     * @param  array<string, mixed>|null  $condition
     * @param  Closure(string): mixed  $value  Reads a field's current value.
     */
    public function passes(?array $condition, Closure $value): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }

        return $this->node($condition, $value);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function node(array $node, Closure $value): bool
    {
        if (array_key_exists('all', $node)) {
            foreach ((array) $node['all'] as $child) {
                if (! $this->node((array) $child, $value)) {
                    return false;
                }
            }

            return true;
        }

        if (array_key_exists('any', $node)) {
            foreach ((array) $node['any'] as $child) {
                if ($this->node((array) $child, $value)) {
                    return true;
                }
            }

            return $node['any'] === [];
        }

        return $this->clause($node, $value);
    }

    /**
     * @param  array<string, mixed>  $clause
     */
    private function clause(array $clause, Closure $value): bool
    {
        $op = (string) ($clause['op'] ?? '');
        if (! array_key_exists($op, self::OPERATORS)) {
            throw new WorkflowException("Unknown condition operator \"{$op}\".");
        }

        $actual = $value((string) ($clause['field'] ?? ''));
        $expected = $clause['value'] ?? null;

        return match ($op) {
            '=' => self::same($actual, $expected),
            '!=' => ! self::same($actual, $expected),
            'in' => collect((array) $expected)->contains(fn ($item) => self::same($actual, $item)),
            'not_in' => ! collect((array) $expected)->contains(fn ($item) => self::same($actual, $item)),
            '>' => is_numeric($actual) && is_numeric($expected) && $actual > $expected,
            '<' => is_numeric($actual) && is_numeric($expected) && $actual < $expected,
            'is_set' => ! self::blank($actual),
            'is_not_set' => self::blank($actual),
        };
    }

    /** Compares loosely across types the way a form stores them ("1" and 1, true and "1"). */
    private static function same(mixed $actual, mixed $expected): bool
    {
        if (is_bool($actual) || is_bool($expected)) {
            return filter_var($actual, FILTER_VALIDATE_BOOL) === filter_var($expected, FILTER_VALIDATE_BOOL);
        }

        return (string) $actual === (string) $expected;
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
