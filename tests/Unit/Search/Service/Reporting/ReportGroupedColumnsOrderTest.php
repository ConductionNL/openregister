<?php

/**
 * Tests the ordering and cutting of a grouped section's rows on its calculated columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupedColumns::class)]
final class ReportGroupedColumnsOrderTest extends TestCase {
	/**
	 * Three groups with one numeric column.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(): array {
		return [
			['key' => 'b', 'values' => ['clicks' => 5]],
			['key' => 'a', 'values' => ['clicks' => 9]],
			['key' => 'c', 'values' => ['clicks' => 5]],
		];
	}

	/**
	 * The metrics the section lists.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function metrics(): array {
		return [['as' => 'clicks'], ['as' => 'ctr']];
	}

	/**
	 * A section without `orderBy` keeps its groups as they came and reports their count.
	 *
	 * @return void
	 */
	public function testWithoutOrderByTheGroupsAreKeptAsTheyCame(): void {
		$result = ReportGroupedColumns::ranked(groups: self::rows(), section: ['limit' => 1]);

		$this->assertSame(expected: ['b', 'a', 'c'], actual: array_column($result['groups'], 'key'));
		$this->assertSame(expected: 3, actual: $result['total']);
		$this->assertFalse(condition: ReportGroupedColumns::orders(section: []));
		$this->assertTrue(condition: ReportGroupedColumns::orders(section: ['orderBy' => ['clicks']]));
	}

	/**
	 * A bare column key sorts descending, and equal values fall back to the group key.
	 *
	 * @return void
	 */
	public function testABareColumnSortsDescendingWithTheKeyAsTieBreak(): void {
		$result = ReportGroupedColumns::ranked(groups: self::rows(), section: ['orderBy' => ['clicks']]);

		$this->assertSame(expected: ['a', 'b', 'c'], actual: array_column($result['groups'], 'key'));
	}

	/**
	 * An entry with `asc` reverses the order, and the limit cuts after sorting while the total stays whole.
	 *
	 * @return void
	 */
	public function testAscendingOrderAndLimitCutAfterSorting(): void {
		$section = ['orderBy' => [['as' => 'clicks', 'direction' => 'asc']], 'limit' => 2];

		$result = ReportGroupedColumns::ranked(groups: self::rows(), section: $section);

		$this->assertSame(expected: ['b', 'c'], actual: array_column($result['groups'], 'key'));
		$this->assertSame(expected: 3, actual: $result['total']);
	}

	/**
	 * A non-numeric or missing column value counts as zero.
	 *
	 * @return void
	 */
	public function testAMissingOrTextValueSortsAsZero(): void {
		$groups = [
			['key' => 'x', 'values' => ['clicks' => 'n/a']],
			['key' => 'y', 'values' => []],
			['key' => 'z', 'values' => ['clicks' => '2']],
		];

		$result = ReportGroupedColumns::ranked(groups: $groups, section: ['orderBy' => ['clicks']]);

		$this->assertSame(expected: ['z', 'x', 'y'], actual: array_column($result['groups'], 'key'));
	}

	/**
	 * Validation passes for a listed column and a whole-number limit, and does nothing without `orderBy`.
	 *
	 * @return void
	 */
	public function testAListedColumnAndAWholeLimitAreAccepted(): void {
		ReportGroupedColumns::assertValid(section: ['orderBy' => ['ctr'], 'limit' => 3], metrics: self::metrics());
		ReportGroupedColumns::assertValid(section: ['limit' => 0], metrics: self::metrics());

		$this->addToAssertionCount(count: 1);
	}

	/**
	 * An `orderBy` that names a column the section does not list is refused with its name.
	 *
	 * @return void
	 */
	public function testAnUnlistedColumnIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '`orderBy` names the column `position`, which the section does not list.');

		ReportGroupedColumns::assertValid(section: ['orderBy' => ['position']], metrics: self::metrics());
	}

	/**
	 * A limit that is not a whole number of 1 or more is refused.
	 *
	 * @return void
	 */
	public function testALimitBelowOneOrNotAnIntegerIsRefused(): void {
		foreach ([0, -2, '3', 1.5] as $limit) {
			try {
				ReportGroupedColumns::assertValid(section: ['orderBy' => ['clicks'], 'limit' => $limit], metrics: self::metrics());
				$this->fail(message: 'limit '.var_export($limit, true).' was accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: '`limit` MUST be a whole number of 1 or more', actual: $e->getMessage());
			}
		}
	}

	/**
	 * An entry that is empty, not a string, or has a direction other than asc/desc is refused.
	 *
	 * @return void
	 */
	public function testAMalformedOrderByEntryIsRefused(): void {
		$bad = [[''], [['as' => 'clicks', 'direction' => 'up']], [['direction' => 'asc']], [5]];

		foreach ($bad as $orderBy) {
			try {
				ReportGroupedColumns::assertValid(section: ['orderBy' => $orderBy], metrics: self::metrics());
				$this->fail(message: 'orderBy '.json_encode($orderBy).' was accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: '`orderBy` entries MUST be a column key or `{as, direction}` with `asc` or `desc`.', actual: $e->getMessage());
			}
		}
	}
}//end class
