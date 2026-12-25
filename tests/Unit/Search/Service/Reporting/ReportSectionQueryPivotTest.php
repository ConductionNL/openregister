<?php

/**
 * Tests the queries a pivot or multi-metric grouped section sends and the table it answers with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

final class ReportSectionQueryPivotTest extends TestCase {

	/** @var list<AggregationQuery> */
	private array $sent = [];

	/**
	 * @param list<array<string, mixed>> $answers The runner's answers, one per query in order.
	 */
	private function query(array $answers): ReportSectionQuery {
		$this->sent = [];
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $registerRef, string $schemaRef, AggregationQuery $query) use (&$answers): array {
			$this->sent[] = $query;
			return array_shift($answers) ?? [];
		});

		return new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case']], []);
	}

	public function testAPivotAsksForThePairsTheRowsTheColumnsAndTheWholeAndAnswersATable(): void {
		$data = $this->query([
			['groups' => [
				['keys' => ['type' => 'a', 'month' => 'jan'], 'value' => 2],
				['keys' => ['type' => 'b', 'month' => 'feb'], 'value' => 3],
			]],
			['groups' => [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 3]]],
			['groups' => [['key' => 'jan', 'value' => 2], ['key' => 'feb', 'value' => 3]]],
			['count' => 5],
		])->data(self::source(), ['groupBy' => ['type', 'month']], new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame([['fields' => ['type', 'month']], ['field' => 'type'], ['field' => 'month'], null], array_map(static fn (AggregationQuery $q): ?array => $q->groupBy, $this->sent));
		$this->assertSame(['type', 'jan', 'feb', 'Total'], $data['table']['columns']);
		$this->assertSame([['a', 2, 0, 2], ['b', 0, 3, 3], ['Total', 2, 3, 5]], $data['table']['rows']);
		$this->assertSame([['key' => 'a / jan', 'value' => 2], ['key' => 'b / feb', 'value' => 3]], $data['groups']);
	}

	public function testSeveralMetricsAreOneQueryWithAColumnPerMetricInOrder(): void {
		$data = $this->query([
			['groups' => [['key' => 'mail', 'values' => ['count' => 4, 'avg_duration' => 2.5, 'sum_amount' => 100]]]],
		])->data(
			self::source(),
			['groupBy' => 'channel', 'metrics' => [['metric' => 'count'], ['metric' => 'avg', 'field' => 'duration'], ['metric' => 'sum', 'field' => 'amount']]],
			new ReportPeriod('2026-01-01', '2026-03-31')
		);

		$this->assertCount(1, $this->sent);
		$this->assertSame(['count', 'avg', 'sum'], array_column($this->sent[0]->getMetrics(), 'metric'));
		$this->assertSame(['count', 'avg_duration', 'sum_amount'], array_column($this->sent[0]->metrics ?? [], 'as'));
		$this->assertSame(['channel', 'count', 'avg_duration', 'sum_amount'], $data['table']['columns']);
		$this->assertSame([['mail', 4, 2.5, 100]], $data['table']['rows']);
		$this->assertSame([['key' => 'mail', 'value' => 4]], $data['groups']);
	}
}
