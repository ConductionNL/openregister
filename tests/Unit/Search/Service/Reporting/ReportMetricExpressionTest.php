<?php

/**
 * The calculated metric's expression and level: what parses, what it asks the
 * aggregation for, and how the value and its level come out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportMetricExpressionTest extends TestCase {

	/**
	 * Meldingen: 200 in all, 125 afgehandeld; `doorlooptijd` sums to 840, averages 4.2.
	 *
	 * @param array<int, array{0: string, 1: string|null, 2: array<string, mixed>}> $asked Collects every aggregation asked.
	 *
	 * @return callable
	 */
	private function meldingen(array &$asked): callable {
		return function (string $metric, ?string $field, array $filter) use (&$asked): int|float {
			$asked[] = [$metric, $field, $filter];
			return match (true) {
				$metric === 'count' && $filter === [] => 200,
				$metric === 'count' && $filter === ['status' => 'afgehandeld'] => 125,
				$metric === 'count' && $filter === ['status' => ['ne' => 'afgehandeld']] => 75,
				$metric === 'sum' && $field === 'doorlooptijd' => 840,
				$metric === 'avg' && $field === 'doorlooptijd' => 4.2,
				default => 0,
			};
		};
	}//end meldingen()

	public function testThePercentageOfClosedMeldingen(): void {
		$asked = [];
		$value = (new ReportMetricExpression("COUNT(status='afgehandeld') / COUNT(*) * 100"))->evaluate($this->meldingen($asked));

		$this->assertSame(62.5, $value);
		$this->assertSame([['count', null, ['status' => 'afgehandeld']], ['count', null, []]], $asked);
	}//end testThePercentageOfClosedMeldingen()

	/**
	 * @return array<string, array{0: string, 1: float}>
	 */
	public static function expressions(): array {
		return [
			'not equal'            => ['count(status != "afgehandeld")', 75.0],
			'average of a field'   => ['AVG(doorlooptijd)', 4.2],
			'precedence'           => ['1 + 2 * 3', 7.0],
			'brackets'             => ['(1 + 2) * 3', 9.0],
			'negation'             => ['-SUM(doorlooptijd) + 1000', 160.0],
			'self metadata field'  => ['COUNT(@self.owner = "admin")', 0.0],
			'subtraction'          => ['SUM(doorlooptijd) - COUNT(*) - 40', 600.0],
			'trailing whitespace'  => ["COUNT(*) \t\n ", 200.0],
		];
	}//end expressions()

	#[DataProvider('expressions')]
	public function testExpressions(string $expression, float $expected): void {
		$asked = [];
		$this->assertEqualsWithDelta($expected, (new ReportMetricExpression($expression))->evaluate($this->meldingen($asked)), 0.0001);
	}//end testExpressions()

	public function testADivisionByZeroHasNoValue(): void {
		$value = (new ReportMetricExpression('COUNT(*) / COUNT(status = "nooit")'))->evaluate(static fn (): int => 0);

		$this->assertNull($value);
	}//end testADivisionByZeroHasNoValue()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badExpressions(): array {
		return [
			'empty'             => [''],
			'unknown function'  => ['STDDEV(doorlooptijd)'],
			'code'              => ['system("ls")'],
			'unclosed'          => ['(COUNT(*)'],
			'trailing'          => ['COUNT(*) 100'],
			'condition no value' => ['COUNT(status =)'],
			'stray character'   => ['COUNT(*) ; 1'],
			'datediff one date' => ['DATEDIFF(@self.updated)'],
			'datediff bad unit' => ["DATEDIFF(@self.updated, @self.created, 'fortnights')"],
			'datediff bare unit' => ['DATEDIFF(@self.updated, @self.created, days)'],
			'sumproduct one field' => ['SUMPRODUCT(position)'],
			'sumproduct string'  => ["SUMPRODUCT(position, 'x')"],
		];
	}//end badExpressions()

	#[DataProvider('badExpressions')]
	public function testAnExpressionOutsideTheGrammarIsRefused(string $expression): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportMetricExpression($expression);
	}//end testAnExpressionOutsideTheGrammarIsRefused()

	public function testDateDiffHandsItsTwoFieldsAndUnitToTheAggregator(): void {
		$asked = [];
		$value = (new ReportMetricExpression("DATEDIFF(@self.updated, @self.created, 'days') + DATEDIFF(afgehandeld_op, gemeld)"))->evaluate(
			static function (string $metric, ?string $field, array $filter, array $dates) use (&$asked): float {
				$asked[] = [$metric, $field, $filter, $dates];
				return 2.5;
			}
		);

		$this->assertSame(5.0, $value);
		$this->assertSame(
			[
				['datediff', null, [], ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days']],
				['datediff', null, [], ['later' => 'afgehandeld_op', 'earlier' => 'gemeld', 'unit' => 'days']],
			],
			$asked
		);
	}//end testDateDiffHandsItsTwoFieldsAndUnitToTheAggregator()

	public function testSumProductOverSumIsTheWeightedMean(): void {
		$asked = [];
		$value = (new ReportMetricExpression('SUMPRODUCT(position, impressions) / SUM(impressions)'))->evaluate(
			static function (string $metric, ?string $field, array $filter, array $dates) use (&$asked): float {
				$asked[] = [$metric, $field, $filter, $dates];
				return match ($metric) {
					'sumproduct' => 260.0,
					default => 40.0,
				};
			}
		);

		// (2 * 10 + 8 * 30) / (10 + 30).
		$this->assertSame(6.5, $value);
		$this->assertSame(
			[
				['sumproduct', null, [], ['factors' => ['position', 'impressions']]],
				['sum', 'impressions', [], []],
			],
			$asked
		);
	}//end testSumProductOverSumIsTheWeightedMean()

	public function testEightyFivePercentIsYellow(): void {
		$thresholds = ReportMetricLevel::thresholds([['level' => 'red'], ['min' => 75, 'level' => 'yellow'], ['min' => 90, 'level' => 'green']]);

		$this->assertSame('yellow', ReportMetricLevel::levelOf(85.0, $thresholds));
		$this->assertSame('green', ReportMetricLevel::levelOf(90.0, $thresholds));
		$this->assertSame('red', ReportMetricLevel::levelOf(12.0, $thresholds));
		$this->assertNull(ReportMetricLevel::levelOf(null, $thresholds));
		$this->assertSame(['green', 'yellow', 'red'], array_column($thresholds, 'level'));
	}//end testEightyFivePercentIsYellow()

	/**
	 * A SUM takes a condition on a field, like COUNT: net sales are one expression of two conditional sums.
	 *
	 * @return void
	 */
	public function testASumTakesACondition(): void {
		$asked     = [];
		$aggregate = static function (string $metric, ?string $field, array $filter) use (&$asked): float {
			$asked[] = [$metric, $field, $filter];
			return match (true) {
				$filter === ['status' => ['ne' => 'refunded']] => 120.5,
				$filter === ['status' => 'refunded'] => 20.25,
				default => 0.0,
			};
		};

		$value = (new ReportMetricExpression("SUM(total, status!='refunded') - SUM(total, status='refunded')"))->evaluate($aggregate);

		$this->assertSame(100.25, $value);
		$this->assertSame(
			[['sum', 'total', ['status' => ['ne' => 'refunded']]], ['sum', 'total', ['status' => 'refunded']]],
			$asked
		);
	}//end testASumTakesACondition()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function conditionalFunctions(): array {
		return [
			'avg' => ['AVG(rate, kind="hourly")', 'avg'],
			'min' => ["MIN(total, status = 'open')", 'min'],
			'max' => ["MAX(total, status != 'open')", 'max'],
		];
	}//end conditionalFunctions()

	#[DataProvider('conditionalFunctions')]
	public function testTheOtherAggregatesTakeAConditionToo(string $expression, string $metric): void {
		$seen = [];
		(new ReportMetricExpression($expression))->evaluate(
			static function (string $m, ?string $field, array $filter) use (&$seen): int {
				$seen = [$m, $filter];
				return 1;
			}
		);

		$this->assertSame($metric, $seen[0]);
		$this->assertNotSame([], $seen[1]);
	}//end testTheOtherAggregatesTakeAConditionToo()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badSumConditions(): array {
		return [
			'comma without condition' => ['SUM(total,)'],
			'condition no value'      => ["SUM(total, status =)"],
			'condition no operator'   => ["SUM(total, status)"],
		];
	}//end badSumConditions()

	#[DataProvider('badSumConditions')]
	public function testABadSumConditionIsRefused(string $expression): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportMetricExpression($expression))->evaluate(static fn (): int => 0);
	}//end testABadSumConditionIsRefused()

	public function testAThresholdWithoutLevelIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		ReportMetricLevel::thresholds([['min' => 90]]);
	}//end testAThresholdWithoutLevelIsRefused()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusalMessages(): array {
		return [
			'operator at the end'   => ['COUNT(*) +', 'The metric expression ends where a value was expected'],
			'empty'                 => ['  ', 'The metric expression is empty'],
			'aggregate no field'    => ['SUM()', 'SUM needs a field'],
			'count of a number'     => ['COUNT(5)', 'COUNT needs a field'],
			'datediff of a number'  => ['DATEDIFF(@self.updated, 5)', 'DATEDIFF needs two date fields'],
			'a string as a value'   => ["'open' + 1", 'The metric expression ends where a value was expected'],
			'unknown function'      => ['STDDEV(x)', 'Unknown function "STDDEV" in the metric expression; use one of COUNT, COUNT_DISTINCT, SUM, AVG, MIN, MAX, DATEDIFF, DATEDIFF_WORKDAYS, SUMPRODUCT, SUMEXPR, ANNUALISE, MEDIAN, P<n>, WITHIN, GROUPS'],
			'sumproduct one field'  => ['SUMPRODUCT(position)', 'The metric expression expects ","'],
			'sumproduct of a string' => ["SUMPRODUCT(position, 'x')", 'SUMPRODUCT needs two number fields'],
			'datediff bare unit'    => ['DATEDIFF(a, b, days)', "DATEDIFF takes its unit quoted, as 'days'"],
			'datediff bad unit'     => ["DATEDIFF(a, b, 'Fortnights')", 'DATEDIFF counts in seconds, minutes, hours, days, weeks, not "fortnights"'],
			'condition no value'    => ['COUNT(status = )', 'COUNT needs a quoted value after = or !='],
			'condition no operator' => ['COUNT(status)', 'The metric expression expects "="'],
			'stray character'       => ['COUNT(*) ; 1', 'The metric expression cannot be read at " ; 1"'],
			'trailing token'        => ['COUNT(*) 100', 'Unexpected "100" in the metric expression'],
		];
	}//end refusalMessages()

	/**
	 * A COUNT condition on a number or a single-quoted string, and a DATEDIFF unit in any case, reach the aggregator as written.
	 *
	 * @return void
	 */
	public function testConditionValuesAndUnitsReachTheAggregatorAsWritten(): void {
		$calls     = [];
		$aggregate = static function (string $metric, ?string $field, array $filter, array $dates) use (&$calls): int {
			$calls[] = [$metric, $field, $filter, $dates];
			return 1;
		};

		(new ReportMetricExpression("count(prio = 3) + COUNT(status != 'open') + DATEDIFF(a, b, 'HOURS') + min(x)"))->evaluate($aggregate);

		$this->assertSame(
			[
				['count', null, ['prio' => '3'], []],
				['count', null, ['status' => ['ne' => 'open']], []],
				[ReportMetricExpression::DATEDIFF, null, [], ['later' => 'a', 'earlier' => 'b', 'unit' => 'hours']],
				['min', 'x', [], []],
			],
			$calls
		);
	}//end testConditionValuesAndUnitsReachTheAggregatorAsWritten()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-count-distinct-values
	 */
	public function testCountDistinctAsksTheAggregatorForADistinctCountOfItsField(): void {
		$calls     = [];
		$aggregate = static function (string $metric, ?string $field, array $filter, array $dates) use (&$calls): int {
			$calls[] = [$metric, $field];
			return ($metric === 'count_distinct') ? 4 : 8;
		};

		$value = (new ReportMetricExpression('count_distinct(userId) / COUNT(*) * 100'))->evaluate($aggregate);

		$this->assertSame([['count_distinct', 'userId'], ['count', null]], $calls);
		$this->assertEqualsWithDelta(50.0, $value, 0.0001);
	}//end testCountDistinctAsksTheAggregatorForADistinctCountOfItsField()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function testWithinAndGroupsNameASectionAndAnEmptySetHasNoValue(): void {
		$calls = [];
		$sets  = ['recentUsers' => ['within' => 4, 'groups' => 4], 'complete' => ['within' => 4, 'groups' => 3]];
		$read  = static function (string $metric, ?string $field) use (&$calls, &$sets): ?int {
			$calls[] = [$metric, $field];
			return ($sets[(string)$field][$metric] ?? null);
		};

		$this->assertEqualsWithDelta(75.0, (new ReportMetricExpression('GROUPS(complete) / WITHIN(recentUsers) * 100'))->evaluate($read), 0.0001);
		$this->assertSame([[ReportMetricExpression::GROUPS, 'complete'], [ReportMetricExpression::WITHIN, 'recentUsers']], $calls);

		$sets = ['recentUsers' => ['within' => 0, 'groups' => 0], 'complete' => ['within' => 0, 'groups' => 0]];
		$this->assertNull((new ReportMetricExpression('GROUPS(complete) / WITHIN(recentUsers) * 100'))->evaluate($read));
	}//end testWithinAndGroupsNameASectionAndAnEmptySetHasNoValue()

	#[DataProvider('refusalMessages')]
	public function testARefusalSaysWhatIsMissing(string $expression, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new ReportMetricExpression($expression);
	}//end testARefusalSaysWhatIsMissing()

	public function testAnAggregationWithoutAValueLeavesTheWholeExpressionWithoutOne(): void {
		$noAverage = static fn (string $metric): ?int => ($metric === 'avg' ? null : 10);

		$this->assertNull((new ReportMetricExpression('AVG(doorlooptijd)'))->evaluate($noAverage));
		$this->assertNull((new ReportMetricExpression('COUNT(*) + AVG(doorlooptijd)'))->evaluate($noAverage));
		$this->assertNull((new ReportMetricExpression('AVG(doorlooptijd) * 2'))->evaluate($noAverage));
		$this->assertSame(20.0, (new ReportMetricExpression('COUNT(*) * 2'))->evaluate($noAverage));
	}//end testAnAggregationWithoutAValueLeavesTheWholeExpressionWithoutOne()

	public function testDateDiffWorkdaysHandsItsFieldsAndCalendarToTheAggregator(): void {
		$asked = [];
		$capture = static function (string $metric, ?string $field, array $filter, array $dates) use (&$asked): int {
			$asked[] = [$metric, $dates];
			return 1;
		};
		(new ReportMetricExpression("DATEDIFF_WORKDAYS(closedAt, startedAt) + datediff_workdays(closedAt, startedAt, 'nl')"))->evaluate($capture);

		$this->assertSame(
			[
				['datediff', ['later' => 'closedAt', 'earlier' => 'startedAt', 'unit' => 'workdays', 'calendar' => null]],
				['datediff', ['later' => 'closedAt', 'earlier' => 'startedAt', 'unit' => 'workdays', 'calendar' => 'nl']],
			],
			$asked
		);

		foreach (['DATEDIFF_WORKDAYS(closedAt)', 'DATEDIFF_WORKDAYS(closedAt, startedAt, nl)'] as $expression) {
			try {
				new ReportMetricExpression($expression);
				$this->fail(sprintf('"%s" parsed', $expression));
			} catch (InvalidArgumentException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}
	}//end testDateDiffWorkdaysHandsItsFieldsAndCalendarToTheAggregator()
}//end class
