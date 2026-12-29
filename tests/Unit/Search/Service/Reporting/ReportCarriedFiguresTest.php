<?php

/**
 * Tests for ReportCarriedFigures: a figure carried across periods, and comparison flags.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-carried-figures/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-may-carry-a-figure-from-period-to-period-and-compare-two-figures-as-a-flag
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCarriedFigures;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportCarriedFigures::class)]
#[UsesClass(ReportGroupedTable::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportCarriedFiguresCheck::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportFigureComparison::class)]
class ReportCarriedFiguresTest extends TestCase {

	/**
	 * A reserves section: opening, closing and floor per reserve.
	 *
	 * @param array<string, mixed> $extra Options to add.
	 *
	 * @return array<string, mixed>
	 */
	private function section(array $extra): array {
		return array_merge(
			[
				'type'    => 'grouped',
				'groupBy' => 'reserve',
				'years'   => 3,
				'metrics' => [
					['metric' => 'sum', 'field' => 'opening', 'as' => 'opening'],
					['metric' => 'sum', 'field' => 'closing', 'as' => 'closing'],
					['metric' => 'max', 'field' => 'floor', 'as' => 'floor'],
					['metric' => 'max', 'field' => 'openingBalance', 'as' => 'openingBalance'],
				],
			],
			$extra
		);
	}//end section()

	/**
	 * One period block with the given rows (`[key, opening, closing, floor, openingBalance]`).
	 *
	 * @param array<int, array<int, mixed>> $rows The table rows.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private function block(array $rows): array {
		$groups = array_map(static fn (array $row): array => ['key' => $row[0], 'value' => $row[1]], $rows);

		return [
			'widget' => ['title' => 'Reserves'],
			'data'   => ['groups' => $groups, 'table' => ['columns' => ['reserve', 'opening', 'closing', 'floor', 'openingBalance'], 'rows' => $rows]],
		];
	}//end block()

	public function testEachPeriodOpensOnThePreviousPeriodsClosing(): void {
		$section = $this->section(['carry' => ['into' => 'opening', 'from' => 'closing', 'start' => 'openingBalance']]);
		$blocks = [
			$this->block([['A', 999, 120, 50, 100], ['B', 999, 30, null, null]]),
			$this->block([['A', 999, 140, 50, 100], ['B', 999, 45, null, null]]),
			$this->block([['A', 999, 90, 50, 100], ['B', 999, 60, null, null]]),
		];

		$out = (new ReportCarriedFigures($section))->apply($blocks, 3);

		$this->assertSame(100, $out[0]['data']['table']['rows'][0][1], 'A opens its first period on its opening balance.');
		$this->assertSame(0, $out[0]['data']['table']['rows'][1][1], 'B has no opening balance and opens on zero.');
		$this->assertSame(120, $out[1]['data']['table']['rows'][0][1]);
		$this->assertSame(30, $out[1]['data']['table']['rows'][1][1]);
		$this->assertSame(140, $out[2]['data']['table']['rows'][0][1]);
		$this->assertSame(45, $out[2]['data']['table']['rows'][1][1]);
		$this->assertSame(140, $out[2]['data']['groups'][0]['value'], 'The groups show the carried first metric too.');
	}//end testEachPeriodOpensOnThePreviousPeriodsClosing()

	public function testACarryWithoutStartOpensOnZeroAndLeavesComparedBlocksAlone(): void {
		$section = $this->section(['carry' => ['into' => 'opening', 'from' => 'closing']]);
		$blocks = [
			$this->block([['A', 7, 120, 50, 100]]),
			$this->block([['A', 7, 140, 50, 100]]),
			$this->block([['A', 7, 80, 50, 100]]),
		];

		$out = (new ReportCarriedFigures($section))->apply($blocks, 2);

		$this->assertSame(0, $out[0]['data']['table']['rows'][0][1]);
		$this->assertSame(120, $out[1]['data']['table']['rows'][0][1]);
		$this->assertSame(7, $out[2]['data']['table']['rows'][0][1], 'A compared period is not part of the chain.');
	}//end testACarryWithoutStartOpensOnZeroAndLeavesComparedBlocksAlone()

	public function testAFlagComparesTwoFiguresAndIsFalseWhenOneIsAbsent(): void {
		$section = $this->section(['flags' => [['name' => 'underFloor', 'left' => 'closing', 'op' => '<', 'right' => 'floor']]]);
		$blocks = [$this->block([['A', 0, 40, 50, 0], ['B', 0, 60, 50, 0], ['C', 0, 10, null, 0]])];

		$out = (new ReportCarriedFigures($section))->apply($blocks, 1);
		$table = $out[0]['data']['table'];

		$this->assertSame('underFloor', $table['columns'][5]);
		$this->assertTrue($table['rows'][0][5]);
		$this->assertFalse($table['rows'][1][5]);
		$this->assertFalse($table['rows'][2][5], 'A reserve without a floor is not under it.');
	}//end testAFlagComparesTwoFiguresAndIsFalseWhenOneIsAbsent()

	public function testEveryComparisonHolds(): void {
		$expected = ['<' => false, '<=' => true, '>' => false, '>=' => true, '=' => true, '!=' => false];
		foreach ($expected as $op => $holds) {
			$section = $this->section(['flags' => [['name' => 'f', 'left' => 'closing', 'op' => $op, 'right' => 'floor']]]);
			$out = (new ReportCarriedFigures($section))->apply([$this->block([['A', 0, 50, 50, 0]])], 1);
			$this->assertSame($holds, $out[0]['data']['table']['rows'][0][5], $op);
		}
	}//end testEveryComparisonHolds()

	public function testASectionWithoutCarryOrFlagsIsUnchanged(): void {
		$blocks = [$this->block([['A', 1, 2, 3, 4]])];

		$this->assertSame($blocks, (new ReportCarriedFigures(['type' => 'grouped', 'groupBy' => 'reserve']))->apply($blocks, 1));
	}//end testASectionWithoutCarryOrFlagsIsUnchanged()

	public function testACarryNamingAFigureTheSectionDoesNotCountIsRefused(): void {
		$section = $this->section(['carry' => ['into' => 'opening', 'from' => 'closingBalance']]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`carry.from` names `closingBalance`');
		(new ReportCarriedFigures($section))->assertValid(0);
	}//end testACarryNamingAFigureTheSectionDoesNotCountIsRefused()
	public function testAFlagNamingAFigureTheSectionDoesNotCountIsRefused(): void {
		$section = $this->section(['flags' => [['name' => 'underFloor', 'left' => 'closng', 'op' => '<', 'right' => 'floor']]]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`flag underFloor.left` names `closng`');
		(new ReportCarriedFigures($section))->assertValid(0);
	}//end testAFlagNamingAFigureTheSectionDoesNotCountIsRefused()

	public function testACarryWithAStartAndKnownFiguresIsAccepted(): void {
		$section = $this->section(['carry' => ['into' => 'opening', 'from' => 'closing', 'start' => 'openingBalance']]);

		(new ReportCarriedFigures($section))->assertValid(0);
		$this->addToAssertionCount(1);
	}//end testACarryWithAStartAndKnownFiguresIsAccepted()
	public function testASectionWithoutCarryOrFlagsIsNotCheckedWhateverItsMetric(): void {
		// A SUMEXPR section is not a metrics table; without carry or flags it must pass as it did before.
		(new ReportCarriedFigures(['type' => 'total', 'metric' => 'SUMEXPR', 'expression' => 'amount * rate']))->assertValid(0);
		$this->addToAssertionCount(1);
	}//end testASectionWithoutCarryOrFlagsIsNotCheckedWhateverItsMetric()
}//end class
