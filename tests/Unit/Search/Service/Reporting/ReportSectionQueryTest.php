<?php

/**
 * Tests for ReportSectionQuery: the total and grouped sections and the refusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportSectionQueryTest extends TestCase {

	/**
	 * The query a section runs, with a runner that records the queries it is given.
	 *
	 * @param array<string, mixed>        $answer  What the runner answers.
	 * @param array<int, AggregationQuery> $queries Receives the queries the runner ran.
	 *
	 * @return ReportSectionQuery
	 */
	private function query(array $answer, array &$queries): ReportSectionQuery {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query) use ($answer, &$queries): array {
				$queries[] = $query;
				return $answer;
			}
		);

		return new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}//end query()

	/**
	 * The source of a section over a register and schema, with an optional template filter.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return ReportSectionSource
	 */
	private function source(array $section): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'cases', 'schema' => 'case']], $section);
	}//end source()

	public function testATotalSectionCountsAllMatchingObjectsInThePeriod(): void {
		$queries = [];
		$section = ['type' => 'total', 'title' => 'All cases'];

		$data = $this->query(['count' => 12], $queries)->data($this->source($section), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame(['groups' => [['key' => 'All cases', 'value' => 12]]], $data);
		$this->assertCount(1, $queries);
		$this->assertSame(AggregationQuery::METRIC_COUNT, $queries[0]->metric);
		$this->assertNull($queries[0]->groupBy);
		$this->assertSame('2026-01-01', array_values($queries[0]->filter)[0]['gte']);
	}//end testATotalSectionCountsAllMatchingObjectsInThePeriod()

	public function testATotalSectionWithoutATitleIsCalledTotalAndReadsAStringValueAsANumber(): void {
		$queries = [];
		$section = ['type' => 'total'];

		$data = $this->query(['value' => '7.5'], $queries)->data($this->source($section), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame([['key' => 'Total', 'value' => 7.5]], $data['groups']);
	}//end testATotalSectionWithoutATitleIsCalledTotalAndReadsAStringValueAsANumber()

	public function testAGroupedSectionGroupsOnTheNamedFieldWithTheNamedMetric(): void {
		$queries = [];
		$section = ['type' => 'grouped', 'groupBy' => 'status', 'metric' => 'sum', 'field' => 'amount'];
		$answer = ['groups' => [['key' => 'open', 'value' => 3]]];

		$data = $this->query($answer, $queries)->data($this->source($section), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame('open', $data['groups'][0]['key']);
		$this->assertSame('sum', $queries[0]->metric);
		$this->assertSame('amount', $queries[0]->field);
		$this->assertSame(['field' => 'status'], $queries[0]->groupBy);
	}//end testAGroupedSectionGroupsOnTheNamedFieldWithTheNamedMetric()

	public function testACountIgnoresTheFieldTheSectionNames(): void {
		$queries = [];
		$section = ['type' => 'grouped', 'groupBy' => 'status', 'field' => 'amount'];

		$this->query(['groups' => []], $queries)->data($this->source($section), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame(AggregationQuery::METRIC_COUNT, $queries[0]->metric);
		$this->assertNull($queries[0]->field);
	}//end testACountIgnoresTheFieldTheSectionNames()

	public function testASectionNeedingObjectsIsRefusedWhenNoneAreAvailable(): void {
		$queries = [];
		$period = new ReportPeriod('2026-01-01', '2026-03-31');

		$sumexpr = ['type' => 'grouped', 'metric' => 'sumexpr', 'groupBy' => 'status'];
		try {
			$this->query([], $queries)->data($this->source($sumexpr), $sumexpr, $period);
			$this->fail('SUMEXPR needs the object metrics.');
		} catch (InvalidArgumentException $exception) {
			$this->assertSame('SUMEXPR is not available here', $exception->getMessage());
		}

		$history = ['type' => 'grouped', 'statusHistory' => 'status'];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A status history section is not available here');
		$this->query([], $queries)->data($this->source($history), $history, $period);
	}//end testASectionNeedingObjectsIsRefusedWhenNoneAreAvailable()

	public function testACurrentValueSectionIsRefusedWhenNoFilterIsAvailable(): void {
		$queries = [];
		$section = [
			'type'         => 'total',
			'currentValue' => [
				'schema'  => 'decision',
				'match'   => ['case'],
				'compare' => ['field' => 'deadline', 'relatedField' => 'decidedOn'],
			],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`currentValue` is not available here');
		$this->query([], $queries)->data($this->source($section), $section, new ReportPeriod('2026-01-01', '2026-03-31'));
	}//end testACurrentValueSectionIsRefusedWhenNoFilterIsAvailable()
}//end class
