<?php

/**
 * Unit tests for AggregateTrend: the change between two figures, and a
 * series with each bucket's previous figure and percentage change.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Aggregation\AggregateTrend;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AggregateTrendTest extends TestCase {
	/**
	 * @return array<string, array{0: mixed, 1: mixed, 2: array{absolute: int|float|null, percentage: float|null}}>
	 */
	public static function changes(): array {
		return [
			'growth'                => [450, 380, ['absolute' => 70, 'percentage' => 18.42]],
			'decline'               => [50, 200, ['absolute' => -150, 'percentage' => -75.0]],
			'numeric strings'       => ['12', '10', ['absolute' => 2, 'percentage' => 20.0]],
			'from zero'             => [5, 0, ['absolute' => 5, 'percentage' => null]],
			'no earlier figure'     => [5, null, ['absolute' => null, 'percentage' => null]],
			'non-numeric later one' => ['n/a', 5, ['absolute' => null, 'percentage' => null]],
		];
	}//end changes()

	/**
	 * @param mixed                                                   $current  The later figure.
	 * @param mixed                                                   $previous The earlier figure.
	 * @param array{absolute: int|float|null, percentage: float|null} $expected The change.
	 *
	 * @return void
	 */
	#[DataProvider('changes')]
	public function testChangeIsTheDifferenceAndItsPercentage(mixed $current, mixed $previous, array $expected): void {
		$this->assertSame($expected, (new AggregateTrend())->change($current, $previous));
	}//end testChangeIsTheDifferenceAndItsPercentage()

	public function testTrendCarriesEachRowsPreviousFigureAndChange(): void {
		$rows = [
			['period' => '2026-01', 'count' => 10],
			['period' => '2026-02', 'count' => 15],
			['period' => '2026-03', 'count' => 0],
			['period' => '2026-04', 'count' => 4],
		];

		$this->assertSame(
			[
				['period' => '2026-01', 'count' => 10, 'previousCount' => null, 'change' => null],
				['period' => '2026-02', 'count' => 15, 'previousCount' => 10, 'change' => 50.0],
				['period' => '2026-03', 'count' => 0, 'previousCount' => 15, 'change' => -100.0],
				['period' => '2026-04', 'count' => 4, 'previousCount' => 0, 'change' => null],
			],
			(new AggregateTrend())->withTrend($rows, 'count')
		);
	}//end testTrendCarriesEachRowsPreviousFigureAndChange()

	public function testTrendNamesThePreviousColumnAfterTheMetric(): void {
		$rows = (new AggregateTrend())->withTrend([['sum' => 1.5], ['sum' => 3.0]], 'sum');

		$this->assertSame(1.5, $rows[1]['previousSum']);
		$this->assertSame(100.0, $rows[1]['change']);
	}//end testTrendNamesThePreviousColumnAfterTheMetric()

	public function testEmptySeriesStaysEmpty(): void {
		$this->assertSame([], (new AggregateTrend())->withTrend([], 'count'));
	}//end testEmptySeriesStaysEmpty()
}//end class
