<?php

/**
 * ReportSeriesSection: a series section counts per interval of the period, every interval present.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSeriesSection;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

final class ReportSeriesSectionTest extends TestCase {
	public function testACountPerMonthOverThePeriodWithEmptyMonthsFilled(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn(new Schema());
		$validator = $this->createMock(TimeseriesRequestValidator::class);
		$sent = [];
		$validator->method('validate')->willReturnCallback(function (array $input) use (&$sent): AggregationQuery {
			$sent[] = $input;
			return $this->createMock(AggregationQuery::class);
		});
		$run = static fn (ReportSectionSource $source, AggregationQuery $query): array => ['groups' => [['key' => '2026-02-01T00:00:00Z', 'value' => 3]]];
		$series = new ReportSeriesSection(services: new AggregationControllerServices($runner, $validator), run: $run);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case', 'filters' => ['status' => 'open']], 'dateField' => 'ingediend'], []);

		$call = ['section' => ['type' => 'series', 'interval' => 'Month'], 'period' => new ReportPeriod('2026-01-01', '2026-03-31')];
		$groups = $series->groups(source: $source, call: $call);

		$this->assertSame([['2026-01', 0], ['2026-02', 3], ['2026-03', 0]], array_map(static fn (array $group): array => [$group['key'], $group['value']], $groups));
		$this->assertSame('ingediend', $sent[0]['field']);
		$this->assertSame('month', $sent[0]['interval']);
		$this->assertSame(['from' => '2026-01-01', 'to' => '2026-04-01'], ['from' => $sent[0]['from'], 'to' => $sent[0]['to']]);
		$this->assertSame(['status' => 'open'], $sent[0]['filter']);
	}
}
