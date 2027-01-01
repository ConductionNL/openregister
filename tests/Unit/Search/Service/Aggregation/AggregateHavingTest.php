<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `having` filter of an aggregate query: parsed only over the query's own
 * metrics, with the six comparison operators and numeric operands, and
 * applied to the grouped rows so that only groups whose figures hold every
 * condition are kept.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateHaving;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AggregateHavingTest extends TestCase
{
    private const METRICS = ['count', 'sum_amount'];

    /** @var AggregateHaving The filter under test. */
    private AggregateHaving $having;

    protected function setUp(): void
    {
        $this->having = new AggregateHaving();
    }

    public static function blanks(): array
    {
        return ['null' => [null], 'empty string' => [''], 'empty array' => [[]]];
    }

    #[DataProvider('blanks')]
    public function testABlankHavingIsNoCondition(mixed $raw): void
    {
        self::assertSame([], $this->having->parse($raw, self::METRICS));
    }

    public function testConditionsAreParsedToFloatsAndABareValueIsEquality(): void
    {
        self::assertSame(
            ['count' => ['gt' => 10.0, 'lte' => 20.0], 'sum_amount' => ['eq' => 99.5]],
            $this->having->parse(['count' => ['gt' => '10', 'lte' => 20], 'sum_amount' => '99.5'], self::METRICS)
        );
    }

    public static function refusals(): array
    {
        return [
            'a scalar names no metric'  => ['count', 'MUST name a metric'],
            'an unknown metric'         => [['avg_x' => ['gt' => 1]], '`having` names "avg_x", which is not one of the metrics (count, sum_amount)'],
            'an unknown operator'       => [['count' => ['like' => 1]], '`having` operator "like" MUST be one of eq, ne, gt, gte, lt, lte'],
            'a non-numeric operand'     => [['count' => ['gt' => 'ten']], '`having[count][gt]` MUST be a number'],
            'a non-numeric bare value'  => [['count' => 'many'], '`having[count][eq]` MUST be a number'],
        ];
    }

    #[DataProvider('refusals')]
    public function testAMalformedHavingIsRefused(mixed $raw, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->having->parse($raw, self::METRICS);
    }

    public static function operators(): array
    {
        // Figures 5, 10 and 15 against the operand 10.
        return [
            'eq'  => ['eq', ['b']],
            'ne'  => ['ne', ['a', 'c']],
            'gt'  => ['gt', ['c']],
            'gte' => ['gte', ['b', 'c']],
            'lt'  => ['lt', ['a']],
            'lte' => ['lte', ['a', 'b']],
        ];
    }

    #[DataProvider('operators')]
    public function testEachOperatorKeepsTheGroupsItHoldsFor(string $operator, array $kept): void
    {
        $rows = [['key' => 'a', 'count' => 5], ['key' => 'b', 'count' => '10'], ['key' => 'c', 'count' => 15.0]];

        $result = $this->having->apply($rows, ['count' => [$operator => 10.0]]);

        self::assertSame($kept, array_column($result, 'key'));
    }

    public function testEveryConditionMustHoldAndAMissingFigureNeverHolds(): void
    {
        $rows = [
            ['key' => 'a', 'count' => 12, 'sum_amount' => 50],
            ['key' => 'b', 'count' => 12, 'sum_amount' => 500],
            ['key' => 'c', 'count' => 30, 'sum_amount' => 50],
            ['key' => 'd', 'sum_amount' => 50],
            ['key' => 'e', 'count' => 'n/a', 'sum_amount' => 50],
        ];

        $result = $this->having->apply($rows, ['count' => ['gt' => 10.0, 'lt' => 20.0], 'sum_amount' => ['lte' => 100.0]]);

        self::assertSame(['a'], array_column($result, 'key'));
        self::assertSame(
            [],
            $this->having->apply([['key' => 'd'], ['key' => 'e', 'count' => 'n/a']], ['count' => ['lt' => 10.0]]),
            'a missing or non-numeric figure is not read as zero'
        );
        self::assertSame($rows, $this->having->apply($rows, []), 'no condition keeps every row');
    }
}
