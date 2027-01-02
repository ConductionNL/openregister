<?php

/**
 * A grouped report section rolled up along a parent relation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportRollUp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportRollUp::class)]
final class ReportRollUpTest extends TestCase {

	/**
	 * A three-level tree: two roots, each with groups, the leaves under the groups.
	 *
	 * @return list<array{key: string, parent?: string, label?: string}>
	 */
	private static function accounts(): array {
		return [
			['key' => '1', 'label' => 'Assets'],
			['key' => '10', 'parent' => '1', 'label' => 'Fixed assets'],
			['key' => '100', 'parent' => '10', 'label' => 'Buildings'],
			['key' => '101', 'parent' => '10', 'label' => 'Inventory'],
			['key' => '11', 'parent' => '1', 'label' => 'Current assets'],
			['key' => '110', 'parent' => '11', 'label' => 'Bank'],
			['key' => '2', 'label' => 'Liabilities'],
			['key' => '20', 'parent' => '2', 'label' => 'Equity'],
			['key' => '200', 'parent' => '20', 'label' => 'Capital'],
		];
	}//end accounts()

	/**
	 * The rows as key => [level, value], for compact assertions.
	 *
	 * @param list<array{key: string, label: string, level: int, value: float}> $rows The rows.
	 *
	 * @return array<string, array{0: int, 1: float}>
	 */
	private static function byKey(array $rows): array {
		$out = [];
		foreach ($rows as $row) {
			$out[$row['key']] = [$row['level'], $row['value']];
		}

		return $out;
	}//end byKey()

	public function testEveryLevelShowsTheSumOfItsChildrenAndTheTotalIsTheSumOfTheLeaves(): void {
		$rows = ReportRollUp::rows(['nodes' => self::accounts(), 'amounts' => ['100' => 500, '101' => 250, '110' => 125.5, '200' => 300]]);

		$this->assertSame(expected: ['1', '10', '100', '101', '11', '110', '2', '20', '200', 'Total'], actual: array_column($rows, 'key'), message: 'depth-first in node order, total last');
		$this->assertSame(
			expected: [
				'1' => [1, 875.5], '10' => [2, 750.0], '100' => [3, 500.0], '101' => [3, 250.0], '11' => [2, 125.5], '110' => [3, 125.5],
				'2' => [1, 300.0], '20' => [2, 300.0], '200' => [3, 300.0], 'Total' => [0, 1175.5],
			],
			actual: self::byKey(rows: $rows)
		);
		$this->assertSame(expected: 'Fixed assets', actual: $rows[1]['label']);
	}//end testEveryLevelShowsTheSumOfItsChildrenAndTheTotalIsTheSumOfTheLeaves()

	public function testACreditBranchIsShownWithItsSignAndTheTotalsFollowIt(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(
			['nodes' => self::accounts(), 'amounts' => ['100' => 500, '110' => 100, '200' => 300]],
			['signs' => ['2' => -1]]
		));

		$this->assertSame(expected: [3, -300.0], actual: $rows['200'], message: 'the sign reaches every node below the branch');
		$this->assertSame(expected: [1, -300.0], actual: $rows['2']);
		$this->assertSame(expected: [0, 300.0], actual: $rows['Total'], message: 'the total adds the signed amounts');
	}//end testACreditBranchIsShownWithItsSignAndTheTotalsFollowIt()

	public function testADeeperNodeMayOverrideItsBranchSign(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(
			['nodes' => self::accounts(), 'amounts' => ['100' => 500, '101' => 200]],
			['signs' => ['1' => -1, '101' => 1]]
		));

		$this->assertSame(expected: [3, -500.0], actual: $rows['100']);
		$this->assertSame(expected: [3, 200.0], actual: $rows['101']);
		$this->assertSame(expected: [2, -300.0], actual: $rows['10']);
	}//end testADeeperNodeMayOverrideItsBranchSign()

	public function testOneSignForTheWholeTreeFlipsEveryNodeAndTheTotal(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(
			['nodes' => self::accounts(), 'amounts' => ['100' => 500, '101' => 250, '200' => 300]],
			['sign' => -1]
		));

		$this->assertSame(expected: [3, -500.0], actual: $rows['100']);
		$this->assertSame(expected: [1, -750.0], actual: $rows['1']);
		$this->assertSame(expected: [1, -300.0], actual: $rows['2']);
		$this->assertSame(expected: [0, -1050.0], actual: $rows['Total']);
	}//end testOneSignForTheWholeTreeFlipsEveryNodeAndTheTotal()

	public function testANodeSignStillWinsOverTheSignOfTheWholeTree(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(
			['nodes' => self::accounts(), 'amounts' => ['100' => 500, '101' => 200, '200' => 300]],
			['sign' => -1, 'signs' => ['101' => 1, '2' => 1]]
		));

		$this->assertSame(expected: [3, -500.0], actual: $rows['100']);
		$this->assertSame(expected: [3, 200.0], actual: $rows['101']);
		$this->assertSame(expected: [3, 300.0], actual: $rows['200'], message: 'the branch the node sign names, and everything below it');
		$this->assertSame(expected: [0, 0.0], actual: $rows['Total'], message: '-500 + 200 + 300');
	}//end testANodeSignStillWinsOverTheSignOfTheWholeTree()

	public function testADepthLimitSumsDeeperLevelsIntoTheirLevelTwoParent(): void {
		$rows = ReportRollUp::rows(['nodes' => self::accounts(), 'amounts' => ['100' => 500, '101' => 250, '110' => 125, '200' => 300]], ['depth' => 2]);

		$this->assertSame(expected: ['1', '10', '11', '2', '20', 'Total'], actual: array_column($rows, 'key'));
		$this->assertSame(expected: ['1' => [1, 875.0], '10' => [2, 750.0], '11' => [2, 125.0], '2' => [1, 300.0], '20' => [2, 300.0], 'Total' => [0, 1175.0]], actual: self::byKey(rows: $rows));
	}//end testADepthLimitSumsDeeperLevelsIntoTheirLevelTwoParent()

	public function testAnAmountOnAKeyOutsideTheTreeIsShownAsARoot(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(['nodes' => self::accounts(), 'amounts' => ['100' => 10, '999' => 5]]));

		$this->assertSame(expected: [1, 5.0], actual: $rows['999']);
		$this->assertSame(expected: [0, 15.0], actual: $rows['Total']);
	}//end testAnAmountOnAKeyOutsideTheTreeIsShownAsARoot()

	public function testAMissingParentOrACycleMakesANodeARoot(): void {
		$nodes = [
			['key' => 'a', 'parent' => 'gone'],
			['key' => 'b', 'parent' => 'c'],
			['key' => 'c', 'parent' => 'b'],
			['key' => 'b', 'parent' => 'a'],
		];
		$rows  = self::byKey(rows: ReportRollUp::rows(['nodes' => $nodes, 'amounts' => ['a' => 1, 'b' => 2, 'c' => 4]]));

		$this->assertSame(expected: [1, 1.0], actual: $rows['a'], message: 'a parent the tree lacks makes a root');
		$this->assertSame(expected: [1, 2.0], actual: $rows['b'], message: 'a cycle is broken, and a repeated key keeps its first parent');
		$this->assertSame(expected: [1, 4.0], actual: $rows['c']);
		$this->assertSame(expected: [0, 7.0], actual: $rows['Total']);
	}//end testAMissingParentOrACycleMakesANodeARoot()

	public function testANodeHangingBelowACycleKeepsItsParent(): void {
		$nodes = [
			['key' => 'a', 'parent' => 'b'],
			['key' => 'b', 'parent' => 'c'],
			['key' => 'c', 'parent' => 'b'],
		];
		$rows  = self::byKey(rows: ReportRollUp::rows(['nodes' => $nodes, 'amounts' => ['a' => 1, 'b' => 2, 'c' => 4]]));

		$this->assertSame(expected: [1, 3.0], actual: $rows['b'], message: 'a cycle member becomes a root and carries the node below it');
		$this->assertSame(expected: [1, 4.0], actual: $rows['c']);
		$this->assertSame(expected: [2, 1.0], actual: $rows['a'], message: 'a node below the cycle stays under its parent');
		$this->assertSame(expected: [0, 7.0], actual: $rows['Total']);
	}//end testANodeHangingBelowACycleKeepsItsParent()

	public function testAnAmountWithoutAGroupValueIsARootAndNotItsOwnChild(): void {
		$rows = self::byKey(rows: ReportRollUp::rows(['nodes' => self::accounts(), 'amounts' => ['100' => 10, '' => 5]]));

		$this->assertSame(expected: [1, 5.0], actual: $rows[''], message: 'the group with no value is one root row');
		$this->assertSame(expected: [1, 10.0], actual: $rows['1'], message: 'the real roots keep their own subtree');
		$this->assertSame(expected: [0, 15.0], actual: $rows['Total']);
	}//end testAnAmountWithoutAGroupValueIsARootAndNotItsOwnChild()

	public function testAnEmptyTreeGivesOnlyAZeroTotal(): void {
		$this->assertSame(expected: [['key' => 'Total', 'label' => 'Total', 'level' => 0, 'value' => 0.0]], actual: ReportRollUp::rows(['nodes' => [], 'amounts' => []]));
	}//end testAnEmptyTreeGivesOnlyAZeroTotal()
}//end class
