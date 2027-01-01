<?php

/**
 * A translated temporal filter or sort is written as SQL on the magic table.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\TemporalPredicateSql;
use OCA\OpenRegister\Service\Calculation\Query\TemporalOrder;
use OCA\OpenRegister\Service\Calculation\Query\TemporalPredicate;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
#[CoversClass(TemporalPredicateSql::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\Query\TemporalOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\Query\TemporalPredicate::class)]
final class TemporalPredicateSqlTest extends TestCase {

	/** @var array<string, mixed> */
	private array $parameters = [];

	/** @var list<array{string, string}> */
	private array $orders = [];

	private TemporalPredicateSql $sql;

	protected function setUp(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
			$name = ':p'.count($this->parameters);
			$this->parameters[$name] = $value;
			return $name;
		});
		$qb->method('addOrderBy')->willReturnCallback(function (string $sort, string $direction) use (&$qb) {
			$this->orders[] = [$sort, $direction];
			return $qb;
		});
		$this->sql = new TemporalPredicateSql(qb: $qb, column: fn (string $property): string => '"'.$property.'"');
	}//end setUp()

	public function testAComparisonBindsTheMomentInTheDatabaseFormatAndZone(): void {
		$predicate = new TemporalPredicate(
			kind: 'compare',
			parts: ['properties' => ['dueDate'], 'operator' => '<', 'value' => new DateTimeImmutable('2026-12-30T13:00:00+01:00')]
		);

		$this->assertSame('"dueDate" < :p0', $this->sql->condition(predicate: $predicate));
		$this->assertSame([':p0' => '2026-12-30 12:00:00'], $this->parameters);
	}//end testAComparisonBindsTheMomentInTheDatabaseFormatAndZone()

	public function testACoalesceOfDatesBecomesCoalesce(): void {
		$predicate = new TemporalPredicate(
			kind: 'compare',
			parts: ['properties' => ['extendedDueDate', 'dueDate'], 'operator' => '>=', 'value' => new DateTimeImmutable('2026-12-30T12:00:00Z')]
		);

		$this->assertSame('COALESCE("extendedDueDate", "dueDate") >= :p0', $this->sql->condition(predicate: $predicate));
	}//end testACoalesceOfDatesBecomesCoalesce()

	public function testAllAndNotNestAndNotKeepsRowsWithoutADate(): void {
		$compare   = new TemporalPredicate(
			kind: 'compare',
			parts: ['properties' => ['dueDate'], 'operator' => '<', 'value' => new DateTimeImmutable('2026-12-30T12:00:00Z')]
		);
		$equals    = new TemporalPredicate(kind: 'equals', parts: ['properties' => ['status'], 'value' => 'open']);
		$predicate = new TemporalPredicate(kind: 'all', parts: ['children' => [$equals, new TemporalPredicate(kind: 'not', parts: ['children' => [$compare]])]]);

		$this->assertSame(
			'("status" = :p0 AND (CASE WHEN "dueDate" < :p1 THEN 0 ELSE 1 END) = 1)',
			$this->sql->condition(predicate: $predicate)
		);
		$this->assertSame('open', $this->parameters[':p0']);
	}//end testAllAndNotNestAndNotKeepsRowsWithoutADate()

	public function testAnOperatorOutsideTheComparisonsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->sql->condition(
			predicate: new TemporalPredicate(
				kind: 'compare',
				parts: ['properties' => ['dueDate'], 'operator' => '; DROP', 'value' => new DateTimeImmutable()]
			)
		);
	}//end testAnOperatorOutsideTheComparisonsIsRefused()

	public function testASortOrdersOnTheStoredDates(): void {
		$this->sql->orderBy(order: new TemporalOrder(properties: ['dueDate'], direction: 'DESC'));

		$this->assertSame([['"dueDate"', 'DESC']], $this->orders);
	}//end testASortOrdersOnTheStoredDates()
}//end class
