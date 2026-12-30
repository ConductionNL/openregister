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

final class ReportSectionQueryMetricsTest extends TestCase {

	/** @var list<AggregationQuery> */
	private array $sent = [];

	/**
	 * @param list<array<string, mixed>> $answers The runner's answers, one per query in order.
	 */
	private function query(array $answers): ReportSectionQuery {
		$this->sent = [];
		$runner = $this->createMock(originalClassName: AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $registerRef, string $schemaRef, AggregationQuery $query) use (&$answers): array {
			$this->sent[] = $query;
			return array_shift($answers) ?? [];
		});

		return new ReportSectionQuery(services: new AggregationControllerServices(runner: $runner, validator: $this->createMock(originalClassName: TimeseriesRequestValidator::class)));
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'case']], section: []);
	}

	public function testSeveralMetricsAreOneQueryWithAColumnPerMetricInOrder(): void {
		$data = $this->query(answers: [
			['groups' => [['key' => 'mail', 'values' => ['count' => 4, 'avg_duration' => 2.5, 'sum_amount' => 100]]]],
		])->data(
			self::source(),
			['groupBy' => 'channel', 'metrics' => [['metric' => 'count'], ['metric' => 'avg', 'field' => 'duration'], ['metric' => 'sum', 'field' => 'amount']]],
			new ReportPeriod(from: '2026-01-01', to: '2026-03-31')
		);

		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$this->assertSame(expected: ['count', 'avg', 'sum'], actual: array_column($this->sent[0]->getMetrics(), 'metric'));
		$this->assertSame(expected: ['count', 'avg_duration', 'sum_amount'], actual: array_column($this->sent[0]->metrics ?? [], 'as'));
		$this->assertSame(expected: ['channel', 'count', 'avg_duration', 'sum_amount'], actual: $data['table']['columns']);
		$this->assertSame(expected: [['mail', 4, 2.5, 100]], actual: $data['table']['rows']);
		$this->assertSame(expected: [['key' => 'mail', 'value' => 4]], actual: $data['groups']);
	}
}
