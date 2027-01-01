<?php

/**
 * Unit tests for VirtualCalculationQuery
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\FieldOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\MagicMapper\VirtualCalculationQuery;
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A list request's filters and sorts on calculations that are not stored reach the query as conditions on stored dates.
 */
#[CoversClass(VirtualCalculationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
final class VirtualCalculationQueryTest extends TestCase {

	private const PROPERTIES = [
		'dueDate'       => ['type' => 'string', 'format' => 'date-time'],
		'isOverdue'     => [
			'type'        => 'boolean',
			'calculation' => ['expression' => ['lt' => [['prop' => 'dueDate'], ['now' => []]]], 'materialise' => false],
		],
		'daysRemaining' => [
			'type'        => 'integer',
			'calculation' => ['expression' => ['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'days']], 'materialise' => false],
		],
		'score'         => ['type' => 'number', 'calculation' => ['expression' => ['multiply' => [['prop' => 'weight'], 2]], 'materialise' => false]],
		'total'         => ['type' => 'number', 'calculation' => ['expression' => ['add' => [1, 2]]]],
	];

	/**
	 * Named parameters the query was given, by name.
	 *
	 * @var array<string, mixed>
	 */
	private array $parameters = [];

	/**
	 * Conditions added to the query.
	 *
	 * @var list<string>
	 */
	private array $wheres = [];

	/**
	 * Sorts added to the query.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $orders = [];

	/**
	 * The recording query.
	 *
	 * @var IQueryBuilder
	 */
	private IQueryBuilder $qb;

	/**
	 * The class under test.
	 *
	 * @var VirtualCalculationQuery
	 */
	private VirtualCalculationQuery $query;

	protected function setUp(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
			$name = ':p'.count($this->parameters);
			$this->parameters[$name] = $value;
			return $name;
		});
		$qb->method('andWhere')->willReturnCallback(function (mixed ...$conditions) use (&$qb) {
			$this->wheres[] = (string) $conditions[0];
			return $qb;
		});
		$qb->method('addOrderBy')->willReturnCallback(function (string $sort, string $direction) use (&$qb) {
			$this->orders[] = [$sort, $direction];
			return $qb;
		});
		$this->qb    = $qb;
		$this->query = new VirtualCalculationQuery();
	}//end setUp()

	public function testOverdueCasesAreSelectedByTheirDeadline(): void {
		$this->assertTrue($this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['isOverdue', 'true']));

		$this->assertSame(['t.due_date < :p0'], $this->wheres);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $this->parameters[':p0']);
	}//end testOverdueCasesAreSelectedByTheirDeadline()

	public function testEveryFilterOfOneRequestComparesWithTheSameMoment(): void {
		$this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['isOverdue', 'true']);
		usleep(1100000);
		$this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['isOverdue', 'true']);

		$this->assertSame($this->parameters[':p0'], $this->parameters[':p1']);
	}//end testEveryFilterOfOneRequestComparesWithTheSameMoment()

	public function testSortingOnDaysRemainingSortsOnTheDueDate(): void {
		$term = new FieldOrder(qb: $this->qb, field: 'daysRemaining', direction: 'asc');

		$this->assertTrue($this->query->order(properties: self::PROPERTIES, term: $term));
		$this->assertSame([['t.due_date', 'ASC']], $this->orders);
	}//end testSortingOnDaysRemainingSortsOnTheDueDate()

	public function testStoredPropertiesAndMaterialisedCalculationsAreLeftToTheColumnFilters(): void {
		$term = new FieldOrder(qb: $this->qb, field: 'total', direction: 'desc');

		$this->assertFalse($this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['dueDate', '2026-12-30']));
		$this->assertFalse($this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['total', '3']));
		$this->assertFalse($this->query->filter(fields: $this->fields(properties: null), filter: ['isOverdue', 'true']));
		$this->assertFalse($this->query->order(properties: self::PROPERTIES, term: $term));
		$this->assertSame([], $this->wheres);
		$this->assertSame([], $this->orders);
	}//end testStoredPropertiesAndMaterialisedCalculationsAreLeftToTheColumnFilters()

	public function testAnUntranslatableFilterIsRefusedByName(): void {
		try {
			$this->query->filter(fields: $this->fields(properties: self::PROPERTIES), filter: ['score', '4']);
			$this->fail('A filter on a calculation without a query form must be refused.');
		} catch (UntranslatableCalculationException $exception) {
			$this->assertSame('score', $exception->calculation);
			$this->assertStringContainsString('"score"', $exception->getMessage());
		}

		$this->assertSame([], $this->wheres);
	}//end testAnUntranslatableFilterIsRefusedByName()

	public function testAnUntranslatableSortIsRefusedByName(): void {
		$this->expectException(UntranslatableCalculationException::class);
		$this->expectExceptionMessage('"score"');

		$this->query->order(properties: self::PROPERTIES, term: new FieldOrder(qb: $this->qb, field: 'score', direction: 'asc'));
	}//end testAnUntranslatableSortIsRefusedByName()

	/**
	 * A filter pass over the recording query for a schema with these properties.
	 *
	 * @param array<string, mixed>|null $properties The schema's properties.
	 *
	 * @return ObjectFilterRun
	 */
	private function fields(?array $properties): ObjectFilterRun {
		$table = new TableFilterRun(qb: $this->qb, query: [], table: new MagicReadTable(schema: $this->createMock(Schema::class)));

		return new ObjectFilterRun(table: $table, properties: ($properties ?? []), isPostgres: true);
	}//end fields()
}//end class
