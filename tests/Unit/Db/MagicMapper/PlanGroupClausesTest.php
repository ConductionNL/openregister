<?php

/**
 * Tests for PlanGroupClauses: the select list and GROUP BY a grouped plan writes, per platform.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\Plan\Aggregate;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Group;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanClauses;
use OCA\OpenRegister\Db\MagicMapper\PlanGroupClauses;
use OCA\OpenRegister\Db\MagicMapper\PlanLayers;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanGroupClauses::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\PlanClauses::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\PlanLayers::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Aggregate::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Group::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
final class PlanGroupClausesTest extends TestCase {

	private static function clauses(string $platform = 'postgres'): PlanGroupClauses {
		$dialect = new ScanTable(name: '', platform: $platform);

		return new PlanGroupClauses(clauses: new PlanClauses(dialect: $dialect), dialect: $dialect);
	}

	private static function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z');
	}

	private static function grouped(array $keys, array $aggregates): PlanLayers {
		return new PlanLayers(plan: new Group(input: self::scan(), keys: $keys, aggregates: $aggregates));
	}

	public function testWithoutAGroupTheSelectListIsTheProjection(): void {
		$plain = new PlanLayers(plan: self::scan());
		$project = new PlanLayers(plan: new Project(input: self::scan(), columns: [new ColumnRef('z', 'a')]));

		$this->assertSame('*', self::clauses()->selectList(layers: $plain));
		$this->assertSame('"z"."a"', self::clauses()->selectList(layers: $project));
		$this->assertSame('', self::clauses()->groupBy(layers: $plain));
	}

	public function testAGroupSelectsItsKeysThenItsNamedAggregates(): void {
		$layers = self::grouped(
			keys: [new ColumnRef('z', 'status')],
			aggregates: [new Aggregate('COUNT', 'total'), new Aggregate('SUM', 'amount', new ColumnRef('z', 'value'))]
		);

		$this->assertSame('"z"."status", COUNT(*) AS "total", SUM("z"."value") AS "amount"', self::clauses()->selectList(layers: $layers));
		$this->assertSame(' GROUP BY "z"."status"', self::clauses()->groupBy(layers: $layers));
	}

	public function testAGroupOfOnlyAggregatesHasNoGroupByClause(): void {
		$layers = self::grouped(keys: [], aggregates: [new Aggregate('COUNT', 'total')]);

		$this->assertSame('COUNT(*) AS "total"', self::clauses()->selectList(layers: $layers));
		$this->assertSame('', self::clauses()->groupBy(layers: $layers));
	}

	public function testGroupByListsEveryKeyInOrder(): void {
		$layers = self::grouped(keys: [new ColumnRef('z', 'a'), new ColumnRef('z', 'b')], aggregates: []);

		$this->assertSame(' GROUP BY "z"."a", "z"."b"', self::clauses()->groupBy(layers: $layers));
	}

	public function testADistinctAggregateWritesDistinctBeforeItsColumn(): void {
		$count = (new Aggregate('COUNT', 'kinds', new ColumnRef('z', 'kind')))->distinct();
		$layers = self::grouped(keys: [], aggregates: [$count]);

		$this->assertSame('COUNT(DISTINCT "z"."kind") AS "kinds"', self::clauses()->selectList(layers: $layers));
	}

	public function testSampleIsTheMinimumOfTheColumn(): void {
		$layers = self::grouped(keys: [], aggregates: [new Aggregate('SAMPLE', 'any', new ColumnRef('z', 'title'))]);

		$this->assertSame('MIN("z"."title") AS "any"', self::clauses()->selectList(layers: $layers));
	}

	public function testGroupConcatJoinsWithASpaceInTheSyntaxOfEachPlatform(): void {
		$layers = self::grouped(keys: [], aggregates: [new Aggregate('GROUP_CONCAT', 'names', new ColumnRef('z', 'name'))]);
		$distinct = self::grouped(keys: [], aggregates: [(new Aggregate('GROUP_CONCAT', 'names', new ColumnRef('z', 'name')))->distinct()]);

		$this->assertSame('STRING_AGG(CAST("z"."name" AS TEXT), \' \') AS "names"', self::clauses()->selectList(layers: $layers));
		$this->assertSame('STRING_AGG(DISTINCT CAST("z"."name" AS TEXT), \' \') AS "names"', self::clauses()->selectList(layers: $distinct));
		$this->assertSame('GROUP_CONCAT(`z`.`name` SEPARATOR \' \') AS `names`', self::clauses(platform: 'mysql')->selectList(layers: $layers));
		$this->assertSame('GROUP_CONCAT(DISTINCT `z`.`name` SEPARATOR \' \') AS `names`', self::clauses(platform: 'mysql')->selectList(layers: $distinct));
		$this->assertSame('GROUP_CONCAT("z"."name", \' \') AS "names"', self::clauses(platform: 'sqlite')->selectList(layers: $layers));
	}

	public function testSqliteRefusesADistinctGroupConcatBecauseItHasNoSeparator(): void {
		$layers = self::grouped(keys: [], aggregates: [(new Aggregate('GROUP_CONCAT', 'names', new ColumnRef('z', 'name')))->distinct()]);

		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('SQLite cannot join distinct values');
		self::clauses(platform: 'sqlite')->selectList(layers: $layers);
	}

	public function testAnAggregateNamedWithMoreThanAPlainIdentifierIsRefused(): void {
		$layers = self::grouped(keys: [], aggregates: [new Aggregate('COUNT', 'total" --')]);

		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('An aggregate must be named a plain identifier');
		self::clauses()->selectList(layers: $layers);
	}

	public function testAProjectionOverAGroupIsRefused(): void {
		$group = new Group(input: self::scan(), keys: [new ColumnRef('z', 'status')], aggregates: []);
		$layers = new PlanLayers(plan: new Project(input: $group, columns: [new ColumnRef('z', 'status')]));

		$this->expectException(InvalidPlan::class);
		$this->expectExceptionMessage('does not compose a projection over a group');
		self::clauses()->selectList(layers: $layers);
	}
}
