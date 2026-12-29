<?php

/**
 * ReportObjectExpression: an arithmetic expression over one object's fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportObjectExpressionTest extends TestCase {
	private static function year(): ReportPeriod {
		return new ReportPeriod(from: '2026-01-01', to: '2026-12-31');
	}

	public function testTheCommutingFormulaOfOneEmployee(): void {
		$expression = ReportObjectExpression::of('distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60');
		$row = ['distanceKmOneWay' => 30, 'daysPerWeek' => '5', 'startDate' => '2026-07-01', 'endDate' => null];

		$this->assertEqualsWithDelta(3210.0, $expression->valueFor($row, self::year()), 0.0001);
		$this->assertSame(['distanceKmOneWay', 'daysPerWeek', 'startDate', 'endDate'], $expression->fields());
	}

	public static function values(): array {
		return [
			'precedence' => ['a + b * 2', ['a' => 1, 'b' => 3], 7.0],
			'brackets' => ['(a + b) * 2', ['a' => 1, 'b' => 3], 8.0],
			'left to right' => ['a - b - 1', ['a' => 10, 'b' => 3], 6.0],
			'negation' => ['-a + 4', ['a' => 1], 3.0],
			'a nested field' => ['@self.version * 2', ['@self' => ['version' => 4]], 8.0],
			'a missing field' => ['a * b', ['a' => 1], null],
			'a field that is not a number' => ['a * 2', ['a' => 'many'], null],
			'division by zero' => ['a / b', ['a' => 1, 'b' => 0], null],
			'months without a range' => ['MONTHS_IN_PERIOD(start, end)', [], 12.0],
			'months of a bad date' => ['months_in_period(start, end) + 1', ['start' => 'x'], null],
		];
	}

	#[DataProvider('values')]
	public function testValuesPerObject(string $text, array $row, ?float $expected): void {
		$value = ReportObjectExpression::of($text)->valueFor($row, self::year());

		if ($expected === null) {
			$this->assertNull($value);
			return;
		}

		$this->assertEqualsWithDelta($expected, $value, 0.0001);
	}

	public function testMonthsWithoutAPeriodHaveNoValue(): void {
		$this->assertNull(ReportObjectExpression::of('MONTHS_IN_PERIOD(start, end)')->valueFor([], null));
	}

	public static function refusals(): array {
		return [
			'empty brackets' => ['SUMEXPR()'],
			'an unclosed bracket' => ['SUMEXPR(a * (b + 1)'],
			'a quoted value' => ["SUMEXPR(a * 'b')"],
			'a dangling operator' => ['SUMEXPR(a *)'],
			'months with one field' => ['SUMEXPR(MONTHS_IN_PERIOD(start))'],
			'two values side by side' => ['SUMEXPR(a b)'],
			'an aggregate inside' => ['SUMEXPR(SUM(a))'],
			'months with a value' => ['SUMEXPR(MONTHS_IN_PERIOD(start, 3))'],
		];
	}

	#[DataProvider('refusals')]
	public function testAMalformedSumExpressionIsRefused(string $metric): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportMetricExpression($metric);
	}

	public function testSumExprHandsTheParsedExpressionToTheAggregator(): void {
		$metric = new ReportMetricExpression('SUMEXPR(a * (b + 1)) / COUNT(*)');
		$calls = [];

		$value = $metric->evaluate(
			function (string $name, ?string $field, array $filter, array $args) use (&$calls): float {
				$calls[] = $name;
				if ($name === ReportMetricExpression::SUMEXPR) {
					$this->assertInstanceOf(ReportObjectExpression::class, $args['expression']);
					$this->assertSame(['a', 'b'], $args['expression']->fields());
					return 30.0;
				}

				return 3.0;
			}
		);

		$this->assertSame([ReportMetricExpression::SUMEXPR, 'count'], $calls);
		$this->assertEqualsWithDelta(10.0, $value, 0.0001);
	}
}
