<?php

/**
 * The field filter a magic-table object filter builds for a declared
 * property and the root column it names, the time window of the audit
 * statistics, and the deny-all clause of an RBAC filter.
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
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ObjectFilterRun::fieldFilter/rootColumn, AuditStatisticsScope::createdInWindow and RbacFilterCall::denyAll.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectFilterRunAndScopesTest extends TestCase {

	private function filters(array $properties, bool $isPostgres=true, ?IQueryBuilder $qb=null): ObjectFilterRun {
		$qb ??= $this->createMock(IQueryBuilder::class);

		return new ObjectFilterRun(new TableFilterRun($qb, [], new MagicReadTable(new Schema())), $properties, $isPostgres);
	}//end filters()

	public function testADeclaredPropertyGetsAFilterOnItsSnakeCaseColumn(): void {
		$qb     = $this->createMock(IQueryBuilder::class);
		$filter = $this->filters(['startDate' => ['type' => 'string', 'format' => 'date']], false, $qb)->fieldFilter('startDate');

		$this->assertNotNull($filter);
		$this->assertSame($qb, $filter->qb);
		$this->assertSame('start_date', $filter->columnName);
		$this->assertSame('string', $filter->propertyType);
		$this->assertFalse($filter->isPostgres);
		$this->assertFalse($filter->translatable);
	}//end testADeclaredPropertyGetsAFilterOnItsSnakeCaseColumn()

	public function testTheFilterCarriesTypeDialectAndTranslatableFlag(): void {
		$filter = $this->filters(['title' => ['type' => 'object', 'translatable' => true]])->fieldFilter('title');

		$this->assertSame('object', $filter?->propertyType);
		$this->assertTrue($filter?->isPostgres);
		$this->assertTrue($filter?->translatable);
	}//end testTheFilterCarriesTypeDialectAndTranslatableFlag()

	public function testAPropertyWithoutATypeIsFilteredAsUntyped(): void {
		$this->assertSame('untyped', $this->filters(['note' => []])->fieldFilter('note')?->propertyType);
	}//end testAPropertyWithoutATypeIsFilteredAsUntyped()

	public function testAPropertyWithAFormatButNoTypeIsFilteredAsAString(): void {
		$this->assertSame('string', $this->filters(['note' => ['format' => 'date']])->fieldFilter('note')?->propertyType);
	}//end testAPropertyWithAFormatButNoTypeIsFilteredAsAString()

	public function testOnlyATrueTranslatableFlagCounts(): void {
		$this->assertFalse($this->filters(['title' => ['translatable' => 'yes']])->fieldFilter('title')?->translatable);
	}//end testOnlyATrueTranslatableFlagCounts()

	public function testAnUndeclaredPropertyHasNoFieldFilter(): void {
		$this->assertNull($this->filters(['title' => ['type' => 'string']])->fieldFilter('other'));
		$this->assertNull($this->filters(['title' => null])->fieldFilter('title'));
	}//end testAnUndeclaredPropertyHasNoFieldFilter()

	public function testANumericPropertyKeyIsFilteredToo(): void {
		$this->assertSame('7', $this->filters([7 => ['type' => 'integer']])->fieldFilter(7)?->columnName);
	}//end testANumericPropertyKeyIsFilteredToo()

	public function testTheRootColumnIsTheSanitisedNameOnTheMainTable(): void {
		$filters = $this->filters([]);

		$this->assertSame('t.owner_id', $filters->rootColumn('ownerId'));
		$this->assertSame('t.a_b', $filters->rootColumn('a-b;'));
	}//end testTheRootColumnIsTheSanitisedNameOnTheMainTable()

	/**
	 * A query builder whose expression builder records every gte/eq it is asked for.
	 *
	 * @param array<int, array<int, mixed>> $calls The recorded calls.
	 *
	 * @return IQueryBuilder
	 */
	private function recordingQb(array &$calls): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('gte')->willReturnCallback(static function ($x, $y) use (&$calls): string {
			$calls[] = ['gte', $x, $y];
			return "{$x} >= {$y}";
		});
		$expr->method('eq')->willReturnCallback(static function ($x, $y) use (&$calls): string {
			$calls[] = ['eq', $x, $y];
			return "{$x} = {$y}";
		});
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value, $type=null) use (&$calls): string {
			$calls[] = ['param', $value, $type];
			return ':p' . count($calls);
		});
		$qb->method('andWhere')->willReturnCallback(static function ($clause) use (&$calls, &$qb) {
			$calls[] = ['where', $clause];
			return $qb;
		});

		return $qb;
	}//end recordingQb()

	public function testTheStatisticsWindowStartsTheGivenHoursAgo(): void {
		$calls = [];
		$scope = new AuditStatisticsScope();
		$scope->hours = 6;

		$before = (new DateTime())->modify('-6 hours')->getTimestamp();
		$clause = $scope->createdInWindow($this->recordingQb($calls));
		$after  = (new DateTime())->modify('-6 hours')->getTimestamp();

		$this->assertSame('param', $calls[0][0]);
		$this->assertSame(IQueryBuilder::PARAM_STR, $calls[0][2]);
		$since = DateTime::createFromFormat('Y-m-d H:i:s', $calls[0][1])->getTimestamp();
		$this->assertGreaterThanOrEqual($before, $since);
		$this->assertLessThanOrEqual($after, $since);
		$this->assertSame(['gte', 'created', ':p1'], $calls[1]);
		$this->assertSame('created >= :p1', $clause);
	}//end testTheStatisticsWindowStartsTheGivenHoursAgo()

	public function testWithoutHoursTheWindowIsADay(): void {
		$calls = [];
		$scope = new AuditStatisticsScope();
		$scope->hours = null;

		$scope->createdInWindow($this->recordingQb($calls));
		$since = DateTime::createFromFormat('Y-m-d H:i:s', $calls[0][1])->getTimestamp();

		$this->assertEqualsWithDelta((new DateTime())->modify('-24 hours')->getTimestamp(), $since, 2);
	}//end testWithoutHoursTheWindowIsADay()

	public function testDenyAllAddsAClauseThatNoRowMeets(): void {
		$calls = [];
		(new RbacFilterCall($this->recordingQb($calls), new Schema()))->denyAll();

		$this->assertSame(
			[['param', 1, IQueryBuilder::PARAM_STR], ['param', 0, IQueryBuilder::PARAM_STR], ['eq', ':p1', ':p2'], ['where', ':p1 = :p2']],
			$calls
		);
	}//end testDenyAllAddsAClauseThatNoRowMeets()
}//end class
