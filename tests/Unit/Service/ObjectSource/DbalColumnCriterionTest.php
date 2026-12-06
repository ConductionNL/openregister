<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One column filter of an external table, directly: comparison operators
 * become bound conditions, a list becomes IN / NOT IN, an empty list matches
 * nothing (in) or everything (notIn), an unknown operator adds nothing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Query\QueryBuilder;
use OCA\OpenRegister\Service\ObjectSource\DbalColumnCriterion;
use PHPUnit\Framework\TestCase;

class DbalColumnCriterionTest extends TestCase
{
    /**
     * The conditions added, in order.
     *
     * @var list<string>
     */
    private array $where = [];

    /**
     * The values bound, in order.
     *
     * @var list<mixed>
     */
    private array $bound = [];

    private function apply(array $criterion): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
            $this->bound[] = $value;

            return ':p'.count($this->bound);
        });
        $qb->method('andWhere')->willReturnCallback(function (string $condition) use ($qb): QueryBuilder {
            $this->where[] = $condition;

            return $qb;
        });

        (new DbalColumnCriterion($qb, '"amount"'))->apply($criterion);
    }

    public function testComparisonsAreBound(): void
    {
        $this->apply(['gt' => 1, 'gte' => 2, 'lt' => 3, 'lte' => 4, 'ne' => 'x']);

        self::assertSame(['"amount" > :p1', '"amount" >= :p2', '"amount" < :p3', '"amount" <= :p4', '"amount" <> :p5'], $this->where);
        self::assertSame([1, 2, 3, 4, 'x'], $this->bound);
    }

    public function testAnUnknownOperatorAddsNothing(): void
    {
        $this->apply(['like' => '%a%', 'eq' => 1]);

        self::assertSame([], $this->where);
        self::assertSame([], $this->bound);
    }

    public function testListsBindEachItem(): void
    {
        $this->apply(['in' => ['a' => 'x', 'b' => 'y'], 'notIn' => [3]]);

        self::assertSame(['"amount" IN (:p1, :p2)', '"amount" NOT IN (:p3)'], $this->where);
        self::assertSame(['x', 'y', 3], $this->bound);
    }

    public function testAnEmptyOrNonListMatchesNothingForInAndEverythingForNotIn(): void
    {
        $this->apply(['in' => [], 'notIn' => 'x']);

        self::assertSame(['1 = 0', '1 = 1'], $this->where);
        self::assertSame([], $this->bound);
    }
}
