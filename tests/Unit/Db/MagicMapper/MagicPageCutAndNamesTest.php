<?php

/**
 * The rows a cross-schema UNION page keeps from its merged batch, and the
 * names the magic-table helpers build for a column: its index name and the
 * column reference a field filter writes.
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

use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionPage;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * MagicUnionPage::cut, MagicTableIndexRun::columnIndexName and ObjectFieldFilter::columnRef.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionPage::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicPageCutAndNamesTest extends TestCase {

	private const ROWS = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];

	public function testTheCutKeepsTheLimitFromTheOffset(): void {
		$page = new MagicUnionPage(['_limit' => 2, '_offset' => 3], 100);

		$this->assertSame(['d', 'e'], $page->cut(self::ROWS));
	}//end testTheCutKeepsTheLimitFromTheOffset()

	public function testTheCutNeverKeepsMoreThanTheLargestPage(): void {
		$page = new MagicUnionPage(['_limit' => 50, '_offset' => 1], 3);

		$this->assertSame(['b', 'c', 'd'], $page->cut(self::ROWS));
	}//end testTheCutNeverKeepsMoreThanTheLargestPage()

	public function testWithoutALimitTheCutKeepsEverythingFromTheOffset(): void {
		$page = new MagicUnionPage(['_limit' => 'all', '_offset' => 5], 100);

		$this->assertSame(['f', 'g'], $page->cut(self::ROWS));
	}//end testWithoutALimitTheCutKeepsEverythingFromTheOffset()

	public function testANegativeOffsetCutsFromTheStart(): void {
		$page = new MagicUnionPage(['_limit' => 2, '_offset' => -4], 100);

		$this->assertSame(['a', 'b'], $page->cut(self::ROWS));
	}//end testANegativeOffsetCutsFromTheStart()

	public function testAnOffsetPastTheRowsCutsNothing(): void {
		$page = new MagicUnionPage(['_limit' => 2, '_offset' => 9], 100);

		$this->assertSame([], $page->cut(self::ROWS));
	}//end testAnOffsetPastTheRowsCutsNothing()

	public function testTheCutRenumbersTheRowsItKeeps(): void {
		$page = new MagicUnionPage(['_limit' => 1, '_offset' => 2], 100);

		$this->assertSame([0 => 'c'], $page->cut(self::ROWS));
	}//end testTheCutRenumbersTheRowsItKeeps()

	public function testTheColumnIndexNameJoinsTableColumnAndSuffix(): void {
		$run = new MagicTableIndexRun('or_r1_s2', 'oc_or_r1_s2');
		$run->column = 'status';

		$this->assertSame('or_r1_s2_status_facet', $run->columnIndexName('facet'));
		$this->assertSame('or_r1_s2_status_lower', $run->columnIndexName('lower'));
	}//end testTheColumnIndexNameJoinsTableColumnAndSuffix()

	public function testTheColumnIndexNameUsesTheShortTableNameNotThePrefixedOne(): void {
		$run = new MagicTableIndexRun('t', 'oc_t');
		$run->column = 'c';

		$this->assertSame('t_c_idx', $run->columnIndexName('idx'));
	}//end testTheColumnIndexNameUsesTheShortTableNameNotThePrefixedOne()

	public function testTheFieldFilterReferencesItsColumnOnTheMainTableAlias(): void {
		$filter = new ObjectFieldFilter(qb: $this->createMock(IQueryBuilder::class), column: new ObjectFieldColumn(name: 'amount', propertyType: 'number'), isPostgres: true);

		$this->assertSame('t.amount', $filter->columnRef());
		$this->assertFalse($filter->translatable);
	}//end testTheFieldFilterReferencesItsColumnOnTheMainTableAlias()
}//end class
