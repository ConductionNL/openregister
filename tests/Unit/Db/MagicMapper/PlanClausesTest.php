<?php

/**
 * Tests of PlanClauses: the select list, ORDER BY and LIMIT of a plan statement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\PlanClauses;
use OCA\OpenRegister\Db\MagicMapper\PlanLayers;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanClausesTest extends TestCase {

	private static function clauses(string $platform = 'postgres'): PlanClauses {
		return new PlanClauses(dialect: new ScanTable(name: '', platform: $platform));
	}

	private static function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z');
	}

	public function testAColumnIsQuotedForThePlatform(): void {
		$this->assertSame('"z"."title"', self::clauses()->column(ref: new ColumnRef('z', 'title')));
		$this->assertSame('`z`.`title`', self::clauses(platform: 'mysql')->column(ref: new ColumnRef('z', 'title')));
	}

	public function testAColumnThatIsNotAPlainIdentifierIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		self::clauses()->column(ref: new ColumnRef('z', 'title" --'));
	}

	public function testWithoutAProjectionEveryColumnIsSelected(): void {
		$this->assertSame('*', self::clauses()->columns(project: null));
		$this->assertSame('*', self::clauses()->columns(project: new Project(input: self::scan(), columns: [])));
	}

	public function testAProjectionSelectsItsColumns(): void {
		$project = new Project(input: self::scan(), columns: [new ColumnRef('z', 'a'), new ColumnRef('z', 'b')]);

		$this->assertSame('"z"."a", "z"."b"', self::clauses()->columns(project: $project));
	}

	public function testOrderByListsEveryKeyWithItsDirection(): void {
		$sort = new Sort(input: self::scan(), keys: [[new ColumnRef('z', 'a'), true], [new ColumnRef('z', 'b'), false]]);

		$this->assertSame(' ORDER BY "z"."a" DESC, "z"."b" ASC', self::clauses()->orderBy(sort: $sort));
		$this->assertSame('', self::clauses()->orderBy(sort: null));
	}

	public function testLimitWritesIntegerLiterals(): void {
		$clauses = self::clauses();
		$skipped = new Slice(input: self::scan(), bounds: new SliceBounds(offset: 3));

		$this->assertSame('', $clauses->limit(slice: null));
		$this->assertSame('', $clauses->limit(slice: new Slice(input: self::scan())));
		$this->assertSame(' LIMIT 2 OFFSET 1', $clauses->limit(slice: new Slice(input: self::scan(), bounds: new SliceBounds(offset: 1, limit: 2))));
		$this->assertSame(' LIMIT '.PHP_INT_MAX.' OFFSET 3', $clauses->limit(slice: $skipped));
	}

	/**
	 * A plan sorted by one column, projecting another or every column, distinct or not.
	 *
	 * @param string      $sortedBy  The sort column.
	 * @param string|null $projected The projected column, null for every column.
	 * @param bool        $distinct  Whether the plan is distinct.
	 *
	 * @return PlanLayers
	 */
	private static function layers(string $sortedBy, ?string $projected, bool $distinct): PlanLayers {
		$plan = new Sort(input: self::scan(), keys: [[new ColumnRef('z', $sortedBy), false]]);
		if ($projected !== null) {
			$plan = new Project(input: $plan, columns: [new ColumnRef('z', $projected)]);
		}

		if ($distinct === true) {
			$plan = new Distinct(input: $plan);
		}

		return new PlanLayers(plan: $plan);
	}

	public function testADistinctProjectionCannotBeSortedByAColumnItLeavesOut(): void {
		$this->expectException(InvalidPlan::class);
		self::clauses()->assertSortable(layers: self::layers(sortedBy: 'b', projected: 'a', distinct: true));
	}

	public function testASortWithoutDistinctOrOnAProjectedColumnIsAllowed(): void {
		self::clauses()->assertSortable(layers: self::layers(sortedBy: 'b', projected: 'a', distinct: false));
		self::clauses()->assertSortable(layers: self::layers(sortedBy: 'a', projected: 'a', distinct: true));
		self::clauses()->assertSortable(layers: self::layers(sortedBy: 'b', projected: null, distinct: true));
		$this->addToAssertionCount(3);
	}
}
