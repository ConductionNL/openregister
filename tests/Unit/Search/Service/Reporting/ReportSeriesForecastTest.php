<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportSeriesForecast directly: a linear trend follows the least-squares line,
 * a moving average repeats the mean of its window, too little history adds no
 * bucket and says why, projected buckets are marked, a malformed option is
 * refused, and the labels of the following periods.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\UsesClass;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSeriesForecast;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSeriesForecast::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[CoversMethod(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class, 'followingLabels')]
final class ReportSeriesForecastTest extends TestCase {

	private static function series(array $values): array {
		$groups = [];
		foreach ($values as $index => $value) {
			$groups[] = ['key' => sprintf('2026-%02d', $index + 1), 'value' => $value];
		}

		return $groups;
	}

	private static function forecast(array $option): ReportSeriesForecast {
		return new ReportSeriesForecast(['type' => 'series', 'forecast' => $option]);
	}

	public function testALinearTrendFollowsTheLeastSquaresLine(): void {
		// Twelve months on the line 10 + 2x, with noise that cancels out.
		$values = [10, 13, 14, 15, 18, 21, 22, 23, 26, 29, 30, 31];
		$result = self::forecast(['method' => 'linear', 'periods' => 3])
			->project(self::series($values), ['2027-01', '2027-02', '2027-03']);

		// Reference: slope = Sxy / Sxx and intercept = mean(y) - slope * mean(x).
		$meanX = 5.5;
		$meanY = array_sum($values) / 12;
		$sxy = 0.0;
		$sxx = 0.0;
		foreach ($values as $x => $y) {
			$sxy += ($x - $meanX) * ($y - $meanY);
			$sxx += ($x - $meanX) ** 2;
		}

		$slope = $sxy / $sxx;
		$intercept = $meanY - ($slope * $meanX);

		$this->assertCount(15, $result['groups']);
		$projected = array_slice($result['groups'], 12);
		foreach ($projected as $step => $group) {
			$this->assertSame(['2027-01', '2027-02', '2027-03'][$step], $group['key']);
			$this->assertTrue($group['forecast']);
			$this->assertEqualsWithDelta(round($intercept + ($slope * (12 + $step)), 2), $group['value'], 0.0001);
		}

		$this->assertArrayNotHasKey('forecast', $result['groups'][11]);
		$this->assertSame(['method' => 'linear', 'periods' => 3], $result['forecast']);
	}

	public function testAMovingAverageRepeatsTheMeanOfItsWindow(): void {
		$result = self::forecast(['method' => 'movingAverage', 'periods' => 2, 'window' => 4])
			->project(self::series([1, 2, 10, 20, 30, 40]), ['2026-07', '2026-08']);

		$this->assertSame(
			[['key' => '2026-07', 'value' => 25.0, 'forecast' => true], ['key' => '2026-08', 'value' => 25.0, 'forecast' => true]],
			array_slice($result['groups'], 6)
		);
		$this->assertSame(2, $result['forecast']['periods']);
	}

	public function testAFallingTrendStopsAtZero(): void {
		$result = self::forecast(['method' => 'linear', 'periods' => 2])
			->project(self::series([6, 3]), ['2026-03', '2026-04']);

		$this->assertSame([0.0, 0.0], array_column(array_slice($result['groups'], 2), 'value'));
	}

	public function testTooLittleHistoryShowsNoForecastAndSaysWhy(): void {
		$groups = self::series([7]);
		$result = self::forecast(['method' => 'linear', 'periods' => 3])->project($groups, ['2026-02', '2026-03', '2026-04']);

		$this->assertSame($groups, $result['groups']);
		$this->assertSame(0, $result['forecast']['periods']);
		$this->assertSame('No forecast: the linear method needs at least 2 periods of history, this series has 1.', $result['forecast']['note']);

		$average = self::forecast(['method' => 'movingAverage', 'periods' => 1])->project(self::series([1, 2]), ['2026-03']);
		$this->assertCount(2, $average['groups']);
		$this->assertStringContainsString('needs at least 3 periods', $average['forecast']['note']);
	}

	public function testASectionWithoutForecastLeavesItsDataAsItIs(): void {
		$data = ['groups' => [['key' => '2026-01', 'value' => 3]]];
		$forecast = new ReportSeriesForecast(['type' => 'grouped', 'groupBy' => 'status']);

		$this->assertSame(['none', 0], [$forecast->method, $forecast->periods]);
		$this->assertSame($data, $forecast->apply($data, new ReportPeriod('2026-01-01', '2026-01-31')));
	}

	public function testApplyAppendsTheNextPeriodsOfTheSectionsInterval(): void {
		$forecast = new ReportSeriesForecast(['type' => 'series', 'interval' => 'QUARTER', 'forecast' => ['periods' => 1]]);
		$data = $forecast->apply(
			['groups' => [['key' => '2026-Q1', 'value' => 1], ['key' => '2026-Q2', 'value' => 2]], 'extra' => 'kept'],
			new ReportPeriod('2026-01-01', '2026-06-30')
		);

		$this->assertSame(['key' => '2026-Q3', 'value' => 3.0, 'forecast' => true], $data['groups'][2]);
		$this->assertSame(['method' => 'linear', 'periods' => 1], $data['forecast']);
		$this->assertSame('kept', $data['extra']);
	}

	public function testTheDefaultsAreLinearAndAWindowOfThree(): void {
		$forecast = self::forecast(['periods' => 1]);

		$this->assertSame(['linear', 1, 3, 2], [$forecast->method, $forecast->periods, $forecast->window, $forecast->needed()]);
	}

	/**
	 * A malformed forecast option is refused with a message naming it.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $message A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformedSections')]
	public function testAMalformedForecastIsRefused(array $section, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new ReportSeriesForecast($section);
	}

	public static function malformedSections(): array {
		return [
			'not a series' => [['type' => 'grouped', 'forecast' => ['periods' => 1]], 'on a series section'],
			'not an object' => [['type' => 'series', 'forecast' => 3], 'on a series section'],
			'unknown method' => [['type' => 'series', 'forecast' => ['method' => 'arima', 'periods' => 1]], '`forecast.method`'],
			'no periods' => [['type' => 'series', 'forecast' => ['method' => 'linear']], '`forecast.periods`'],
			'too many periods' => [['type' => 'series', 'forecast' => ['periods' => 25]], '`forecast.periods`'],
			'periods as text' => [['type' => 'series', 'forecast' => ['periods' => '3']], '`forecast.periods`'],
			'window of one' => [['type' => 'series', 'forecast' => ['method' => 'movingAverage', 'periods' => 1, 'window' => 1]], '`forecast.window`'],
		];
	}

	public function testTheFollowingLabelsStartAfterThePeriodsLastBucket(): void {
		$this->assertSame(['2027-01', '2027-02', '2027-03'], (new ReportPeriod('2026-01-01', '2026-12-31'))->followingLabels('month', 3));
		$this->assertSame(['2026-04', '2026-05'], (new ReportPeriod('2026-01-01', '2026-03-15'))->followingLabels('month', 2));
		$this->assertSame(['2027-Q1'], (new ReportPeriod('2026-01-01', '2026-12-31'))->followingLabels('quarter', 1));
		$this->assertSame(['2026-W53', '2027-W01'], (new ReportPeriod('2026-12-21', '2026-12-27'))->followingLabels('week', 2));
		$this->assertSame(['2026-01-02T00:00'], (new ReportPeriod('2026-01-01', '2026-01-01'))->followingLabels('hour', 1));
		$oneDay = new ReportPeriod('2026-01-01', '2026-01-01');
		$this->assertSame(['2026-01-02'], $oneDay->followingLabels('fortnight', 1), 'an unknown interval steps by day');
	}
}
