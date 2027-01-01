<?php

/**
 * AggregationReportQuery: the report endpoint's query building and error answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the aggregation report controller support (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportQuery;
use OCA\OpenRegister\Search\Controller\Support\AggregationRun;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for AggregationReportQuery.
 */
class AggregationReportQueryTest extends TestCase {

	/**
	 * The runner.
	 *
	 * @var AggregationRunnerInterface&MockObject
	 */
	private AggregationRunnerInterface&MockObject $runner;

	/**
	 * The timeseries validator.
	 *
	 * @var TimeseriesRequestValidator&MockObject
	 */
	private TimeseriesRequestValidator&MockObject $validator;

	/**
	 * The unit under test.
	 *
	 * @var AggregationReportQuery
	 */
	private AggregationReportQuery $reports;

	/**
	 * Wire the support class over a mocked runner and validator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runner    = $this->createMock(AggregationRunnerInterface::class);
		$this->validator = $this->createMock(TimeseriesRequestValidator::class);
		$this->reports   = new AggregationReportQuery(
			services: new AggregationControllerServices(runner: $this->runner, validator: $this->validator)
		);
	}

	/**
	 * A run on register r, schema s, with this filter.
	 *
	 * @param array $filter The run's filter.
	 *
	 * @return AggregationRun
	 */
	private function aggregationRun(array $filter=[]): AggregationRun {
		$run = new AggregationRun(register: 'r', schema: 's');
		$run->filter = $filter;
		return $run;
	}

	/**
	 * A successful report passes the runner's rows through.
	 *
	 * @return void
	 */
	public function testRunReportReturnsTheRows(): void {
		$query = AggregationQuery::create(metric: 'count');
		$this->runner->expects($this->once())->method('runAdhocByRef')
			->with('r', 's', $query)->willReturn(['value' => 3]);
		$this->assertSame(['value' => 3], $this->reports->runReport(run: $this->aggregationRun(), query: $query));
	}

	/**
	 * A refused report is a 403, a missing register or schema a 404.
	 *
	 * @return void
	 */
	public function testRunReportMapsFailures(): void {
		$query = AggregationQuery::create(metric: 'count');
		$this->runner->method('runAdhocByRef')->willReturnOnConsecutiveCalls(
			$this->throwException(new NotAuthorizedException('no')),
			$this->throwException(new RuntimeException('gone'))
		);
		$refused = $this->reports->runReport(run: $this->aggregationRun(), query: $query);
		$this->assertInstanceOf(JSONResponse::class, $refused);
		$this->assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		$this->assertSame(['error' => 'no'], $refused->getData());
		$missing = $this->reports->runReport(run: $this->aggregationRun(), query: $query);
		$this->assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		$this->assertSame(['error' => 'gone'], $missing->getData());
	}

	/**
	 * The created range is merged onto the filter; a date-only end becomes an exclusive next day.
	 *
	 * @return void
	 */
	public function testWithCreatedRange(): void {
		$this->assertSame(
			['status' => 'open', '_created' => ['gte' => '2026-01-01', 'lt' => '2026-02-01']],
			$this->reports->withCreatedRange(['status' => 'open'], ['from' => '2026-01-01', 'to' => '2026-01-31'])
		);
		$this->assertSame(['a' => 1], $this->reports->withCreatedRange(['a' => 1], ['from' => '', 'to' => '']));
	}

	/**
	 * An existing scalar _created becomes an eq bound next to the range.
	 *
	 * @return void
	 */
	public function testWithCreatedRangeKeepsAnExistingBound(): void {
		$this->assertSame(
			['_created' => ['eq' => '2026-01-05', 'gte' => '2026-01-01']],
			$this->reports->withCreatedRange(['_created' => '2026-01-05'], ['from' => '2026-01-01', 'to' => ''])
		);
		$this->assertSame(
			['_created' => ['ne' => 'x', 'lte' => '2026-01-31T12:00:00Z']],
			$this->reports->withCreatedRange(['_created' => ['ne' => 'x']], ['from' => '', 'to' => '2026-01-31T12:00:00Z'])
		);
	}

	/**
	 * The series query is validated against the run's schema.
	 *
	 * @return void
	 */
	public function testSeriesQueryValidatesAgainstTheSchema(): void {
		$schema = new Schema();
		$query  = AggregationQuery::create(metric: 'count');
		$this->runner->expects($this->once())->method('findSchema')->with('s', 'r')->willReturn($schema);
		$this->validator->expects($this->once())->method('validate')->with(['metric' => 'count'], $schema)->willReturn($query);
		$this->assertSame($query, $this->reports->seriesQuery(run: $this->aggregationRun(), input: ['metric' => 'count']));
	}

	/**
	 * Invalid input is a 400, an unknown schema a 404.
	 *
	 * @return void
	 */
	public function testSeriesQueryMapsFailures(): void {
		$this->runner->method('findSchema')->willReturn(new Schema());
		$this->validator->method('validate')->willReturnOnConsecutiveCalls(
			$this->throwException(new InvalidArgumentException('bad')),
			$this->throwException(new RuntimeException('gone'))
		);
		$bad = $this->reports->seriesQuery(run: $this->aggregationRun(), input: []);
		$this->assertInstanceOf(JSONResponse::class, $bad);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $bad->getStatus());
		$this->assertSame(['error' => 'bad'], $bad->getData());
		$gone = $this->reports->seriesQuery(run: $this->aggregationRun(), input: []);
		$this->assertSame(Http::STATUS_NOT_FOUND, $gone->getStatus());
	}

	/**
	 * A period runs the entry's metric over the run's filter narrowed to the period.
	 *
	 * @return void
	 */
	public function testPeriodResultNarrowsTheFilter(): void {
		$this->runner->expects($this->once())->method('runAdhocByRef')->willReturnCallback(
			function (string $register, string $schema, AggregationQuery $query): array {
				$this->assertSame(['status' => 'open', '_created' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']], $query->filter);
				$this->assertSame('sum', $query->metric);
				$this->assertSame('amount', $query->field);
				return ['value' => 10];
			}
		);
		$result = $this->reports->periodResult(
			run: $this->aggregationRun(['status' => 'open']),
			metric: ['metric' => 'sum', 'field' => 'amount', 'from' => '2026-01-01', 'to' => '2026-03-31']
		);
		$this->assertSame(['value' => 10], $result);
	}

	/**
	 * A bad metric or a bad period bound is a 400 without running anything.
	 *
	 * @return void
	 */
	public function testPeriodResultRefusesBadInput(): void {
		$this->runner->expects($this->never())->method('runAdhocByRef');
		$metric = $this->reports->periodResult(
			run: $this->aggregationRun(),
			metric: ['metric' => 'median', 'field' => 'x', 'from' => '', 'to' => '']
		);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $metric->getStatus());
		$bound = $this->reports->periodResult(
			run: $this->aggregationRun(),
			metric: ['metric' => 'count', 'field' => null, 'from' => 'yesterday-ish', 'to' => '']
		);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $bound->getStatus());
	}

	/**
	 * The header carries the period's label and both bounds.
	 *
	 * @return void
	 */
	public function testPeriodHeader(): void {
		$this->assertSame(
			['label' => 'Q1 2026', 'from' => '2026-01-01', 'to' => '2026-03-31'],
			$this->reports->periodHeader(['from' => '2026-01-01', 'to' => '2026-03-31'])
		);
	}
}
