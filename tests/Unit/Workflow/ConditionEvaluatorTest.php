<?php

use App\Exceptions\WorkflowException;
use App\Services\Workflow\ConditionEvaluator;

function evaluate(?array $condition, array $values): bool
{
    return (new ConditionEvaluator)->passes($condition, fn (string $field) => $values[$field] ?? null);
}

test('no condition always passes', function (): void {
    expect(evaluate(null, []))->toBeTrue()
        ->and(evaluate([], []))->toBeTrue();
});

test('each operator compares the field value', function (string $op, mixed $value, mixed $actual, bool $expected): void {
    expect(evaluate(['all' => [['field' => 'risk', 'op' => $op, 'value' => $value]]], ['risk' => $actual]))->toBe($expected);
})->with([
    'equal' => ['=', 'high', 'high', true],
    'equal, different' => ['=', 'high', 'low', false],
    'not equal' => ['!=', 'high', 'low', true],
    'in' => ['in', ['high', 'medium'], 'medium', true],
    'in, missing' => ['in', ['high', 'medium'], 'low', false],
    'not in' => ['not_in', ['high'], 'low', true],
    'greater than' => ['>', 2, 3, true],
    'greater than, equal' => ['>', 3, 3, false],
    'less than' => ['<', 3, 2, true],
    'is set' => ['is_set', null, 'x', true],
    'is set, empty' => ['is_set', null, '', false],
    'is not set' => ['is_not_set', null, null, true],
    'is not set, filled' => ['is_not_set', null, 'x', false],
]);

test('any passes when one clause passes and all needs every clause', function (): void {
    $high = ['field' => 'risk', 'op' => '=', 'value' => 'high'];
    $pep = ['field' => 'pep', 'op' => '=', 'value' => true];

    expect(evaluate(['any' => [$high, $pep]], ['risk' => 'low', 'pep' => true]))->toBeTrue()
        ->and(evaluate(['all' => [$high, $pep]], ['risk' => 'low', 'pep' => true]))->toBeFalse()
        ->and(evaluate(['all' => [['any' => [$high, $pep]], ['field' => 'form', 'op' => '=', 'value' => 'new']]], ['risk' => 'high', 'form' => 'new']))->toBeTrue();
});

test('an unknown operator is refused', function (): void {
    expect(fn () => evaluate(['all' => [['field' => 'risk', 'op' => 'like', 'value' => 'h']]], []))
        ->toThrow(WorkflowException::class);
});
