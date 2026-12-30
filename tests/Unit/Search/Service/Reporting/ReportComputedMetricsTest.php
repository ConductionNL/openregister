<?php

/**
 * Computed metrics between metrics and groups: a ratio per group, an amount
 * times a rate to the cent, and an annualised recurring amount.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

final class ReportComputedMetricsTest extends TestCase {

	/** @var list<AggregationQuery> */
	private array $sent = [];

	/**
	 * A section query whose runner answers each query through `$answer`.
	 *
	 * @param callable $answer `fn(AggregationQuery): array`.
	 *
	 * @return ReportSectionQuery
	 */
	private function sectionQuery(callable $answer): ReportSectionQuery {
		$this->sent = [];
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $register, string $schema, AggregationQuery $query) use ($answer): array {
			$this->sent[] = $query;
			return $answer($query);
		});

		return new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}//end sectionQuery()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead'], 'dateField' => 'created'], []);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-12-31');
	}//end period()

	/**
	 * Leads per owner: anna 4 of 10 won, bram 0 of 3, and no leads at all for a third owner
	 * that only has won leads counted (cannot happen, but the ratio must stay defined).
	 *
	 * @param AggregationQuery $query The query.
	 *
	 * @return array<string, mixed>
	 */
	private static function leadsPerOwner(AggregationQuery $query): array {
		if (($query->filter['status'] ?? null) === 'won') {
			return ['groups' => [['key' => 'anna', 'count' => 4]]];
		}

		return ['groups' => [['key' => 'anna', 'count' => 10], ['key' => 'bram', 'count' => 3], ['key' => 'cleo', 'count' => 0]]];
	}//end leadsPerOwner()

	public function testARatioBetweenGroupsAppearsPerGroupAndADivisionByZeroIsEmpty(): void {
		$section = ['type' => 'metric', 'title' => 'Conversion', 'groupBy' => 'owner', 'expression' => "COUNT(status='won') / COUNT(*) * 100", 'decimals' => 1, 'unit' => '%'];
		$data = $this->sectionQuery(self::leadsPerOwner(...))->data(self::source(), $section, self::period());

		$this->assertSame(
			[['key' => 'anna', 'value' => 40.0], ['key' => 'bram', 'value' => 0.0], ['key' => 'cleo', 'value' => null]],
			$data['groups']
		);
		$this->assertSame(1, $data['metric']['decimals']);
		$this->assertSame('%', $data['metric']['unit']);
		$this->assertCount(2, $this->sent, 'each aggregation runs once, grouped');
		foreach ($this->sent as $query) {
			$this->assertSame(['field' => 'owner'], $query->groupBy);
		}
	}//end testARatioBetweenGroupsAppearsPerGroupAndADivisionByZeroIsEmpty()

	public function testAnAmountTimesARateIsCorrectToTheCent(): void {
		$section = ['type' => 'metric', 'title' => 'Billable', 'expression' => 'SUM(hours) * AVG(rate)', 'decimals' => 2];
		$data = $this->sectionQuery(static fn (AggregationQuery $query): array => ['value' => ($query->field === 'hours' ? 37.5 : 85.15)])
			->data(self::source(), $section, self::period());

		// 37.5 * 85.15 = 3193.125, rounded half up to the cent.
		$this->assertSame(3193.13, $data['groups'][0]['value']);
		$this->assertSame(['sum', 'avg'], array_map(static fn (AggregationQuery $query): string => $query->metric, $this->sent));
	}//end testAnAmountTimesARateIsCorrectToTheCent()

	public function testAnAmountTimesARatePerGroup(): void {
		$section = ['type' => 'metric', 'groupBy' => 'project', 'expression' => 'SUM(hours) * AVG(rate)', 'decimals' => 2];
		$answer = static fn (AggregationQuery $query): array => match ($query->field) {
			'hours' => ['groups' => [['key' => 'alpha', 'value' => 10.1], ['key' => 'beta', 'value' => 2]]],
			default => ['groups' => [['key' => 'alpha', 'value' => '99.99'], ['key' => 'beta', 'value' => 50]]],
		};
		$data = $this->sectionQuery($answer)->data(self::source(), $section, self::period());

		$this->assertSame([['key' => 'alpha', 'value' => 1009.9], ['key' => 'beta', 'value' => 100.0]], $data['groups']);
	}//end testAnAmountTimesARatePerGroup()

	public function testAnnualiseIsTwelveTimesTheMonthlyFigure(): void {
		$section = ['type' => 'metric', 'title' => 'ARR', 'expression' => 'ANNUALISE(SUM(monthlyAmount))', 'decimals' => 2];
		$data = $this->sectionQuery(static fn (): array => ['value' => 1250.5])->data(self::source(), $section, self::period());

		$this->assertSame(15006.0, $data['groups'][0]['value']);
	}//end testAnnualiseIsTwelveTimesTheMonthlyFigure()

	public function testAnnualiseScalesFromAQuarterOrAWeekAndWrapsAnExpression(): void {
		$value = static fn (string $expression): ?float => (new ReportMetricExpression($expression))->evaluate(static fn (): int => 10);

		$this->assertSame(40.0, $value("ANNUALISE(SUM(amount), 'quarter')"));
		$this->assertSame(520.0, $value("annualise(SUM(amount), 'WEEK')"));
		$this->assertSame(240.0, $value('ANNUALISE(SUM(amount) + SUM(extra))'));
		$this->assertNull($value('ANNUALISE(SUM(amount) / (SUM(amount) - SUM(amount)))'));
	}//end testAnnualiseScalesFromAQuarterOrAWeekAndWrapsAnExpression()

	public function testAnnualiseRefusesAnUnknownOrBarePeriod(): void {
		foreach (["ANNUALISE(SUM(a), 'day')", 'ANNUALISE(SUM(a), month)', 'ANNUALISE()'] as $expression) {
			try {
				new ReportMetricExpression($expression);
				$this->fail(sprintf('"%s" parsed', $expression));
			} catch (InvalidArgumentException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}
	}//end testAnnualiseRefusesAnUnknownOrBarePeriod()

	public function testAGroupedMetricRefusesDateDiff(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF cannot be grouped');
		$section = ['type' => 'metric', 'groupBy' => 'owner', 'expression' => 'DATEDIFF(@self.updated, @self.created)'];
		$this->sectionQuery(static fn (): array => [])->data(self::source(), $section, self::period());
	}//end testAGroupedMetricRefusesDateDiff()

	public function testAGroupedMetricRefusesAReferenceToAnotherSection(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('WITHIN cannot be grouped');
		$section = ['type' => 'metric', 'groupBy' => 'owner', 'expression' => 'WITHIN(won) / COUNT(*)'];
		$this->sectionQuery(static fn (): array => [])->data(self::source(), $section, self::period());
	}//end testAGroupedMetricRefusesAReferenceToAnotherSection()

	public function testAGroupedMetricRefusesSumProduct(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SUMPRODUCT cannot be grouped');
		$section = ['type' => 'metric', 'groupBy' => 'owner', 'expression' => 'SUMPRODUCT(position, impressions) / SUM(impressions)'];
		$this->sectionQuery(static fn (): array => [])->data(self::source(), $section, self::period());
	}//end testAGroupedMetricRefusesSumProduct()

	public function testAGroupedMetricRefusesSumExprBeforeAnythingIsSent(): void {
		$query = $this->sectionQuery(static fn (): array => []);
		$section = ['type' => 'metric', 'groupBy' => 'owner', 'expression' => 'SUMEXPR(distance * days) / COUNT(*)'];
		try {
			$query->data(self::source(), $section, self::period());
			$this->fail('a grouped SUMEXPR is refused');
		} catch (InvalidArgumentException $refused) {
			$this->assertSame('SUMEXPR cannot be grouped; leave out groupBy', $refused->getMessage());
		}

		$this->assertSame([], $this->sent, 'nothing reaches the aggregation runner');
	}//end testAGroupedMetricRefusesSumExprBeforeAnythingIsSent()

	public function testAGroupedMetricRefusesAPercentileBeforeAnythingIsSent(): void {
		$query = $this->sectionQuery(static fn (): array => []);
		$section = ['type' => 'metric', 'groupBy' => 'owner', 'expression' => 'MEDIAN(distance)'];
		try {
			$query->data(self::source(), $section, self::period());
			$this->fail('a grouped MEDIAN is refused');
		} catch (InvalidArgumentException $refused) {
			$this->assertSame('PERCENTILE cannot be grouped; leave out groupBy', $refused->getMessage());
		}

		$this->assertSame([], $this->sent, 'nothing reaches the aggregation runner');
	}//end testAGroupedMetricRefusesAPercentileBeforeAnythingIsSent()
}//end class
