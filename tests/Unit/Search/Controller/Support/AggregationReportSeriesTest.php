<?php

/**
 * AggregationReportSeries: a report grouped over time, with its gaps filled.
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
 * @spec exclude Unit test of the aggregation report series support (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportSeries;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportSpec;
use OCA\OpenRegister\Search\Controller\Support\AggregationRun;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AggregationReportSeries.
 */
class AggregationReportSeriesTest extends TestCase {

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
	 * The input the validator received.
	 *
	 * @var array|null
	 */
	private ?array $input = null;

	/**
	 * Mock the runner and the validator; the validator records its input.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runner    = $this->createMock(AggregationRunnerInterface::class);
		$this->validator = $this->createMock(TimeseriesRequestValidator::class);
		$this->runner->method('findSchema')->willReturn(new Schema());
	}

	/**
	 * The series over a request carrying these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return AggregationReportSeries
	 */
	private function series(array $params): AggregationReportSeries {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		return new AggregationReportSeries(
			services: new AggregationControllerServices(runner: $this->runner, validator: $this->validator),
			request: $request
		);
	}

	/**
	 * The validator records its input and answers a count query.
	 *
	 * @return void
	 */
	private function validatorAccepts(): void {
		$this->validator->method('validate')->willReturnCallback(
			function (array $input): AggregationQuery {
				$this->input = $input;
				return AggregationQuery::create(metric: 'count');
			}
		);
	}

	/**
	 * A run on register r, schema s, filtered on status open.
	 *
	 * @return AggregationRun
	 */
	private function aggregationRun(): AggregationRun {
		$run = new AggregationRun(register: 'r', schema: 's');
		$run->filter = ['status' => 'open'];
		return $run;
	}

	/**
	 * A spec grouped by these fields with these metric entries.
	 *
	 * @param array $groupFields The group fields.
	 * @param array $entries     The metric entries.
	 *
	 * @return AggregationReportSpec
	 */
	private function spec(array $groupFields, array $entries): AggregationReportSpec {
		return new AggregationReportSpec(groupFields: $groupFields, metrics: null, entries: $entries, having: []);
	}

	/**
	 * A monthly series asks for one date field and one metric, and fills and labels the months.
	 *
	 * @return void
	 */
	public function testAMonthlySeriesIsFilledAndLabelled(): void {
		$this->validatorAccepts();
		$this->runner->method('runAdhocByRef')->willReturn(
			['groups' => [['key' => '2026-03-01T00:00:00Z', 'value' => 4], ['key' => '2026-01-01T00:00:00Z', 'value' => 2]], 'total' => 6]
		);
		$result = $this->series(['from' => '2026-01-01T00:00:00Z', 'to' => '2026-04-01T00:00:00Z'])->reportSeries(
			run: $this->aggregationRun(),
			spec: $this->spec(['@self.created'], [['metric' => 'count', 'field' => null]]),
			interval: 'Month'
		);
		$this->assertSame(
			[
				'field' => '_created',
				'interval' => 'Month',
				'from' => '2026-01-01T00:00:00Z',
				'to' => '2026-04-01T00:00:00Z',
				'metric' => 'count',
				'metricField' => null,
				'filter' => ['status' => 'open'],
				'cumulative' => false,
			],
			$this->input
		);
		$this->assertSame(6, $result['total']);
		$this->assertSame(
			[['key' => '2026-01', 'value' => 2], ['key' => '2026-02', 'value' => 0], ['key' => '2026-03', 'value' => 4]],
			$result['groups']
		);
	}

	/**
	 * Without from and to, a default window for the interval is used.
	 *
	 * @return void
	 */
	public function testWithoutBoundsADefaultWindowIsUsed(): void {
		$this->validatorAccepts();
		$this->runner->method('runAdhocByRef')->willReturn(['groups' => []]);
		$result = $this->series([])->reportSeries(
			run: $this->aggregationRun(),
			spec: $this->spec(['date'], [['metric' => 'count', 'field' => null]]),
			interval: 'month'
		);
		$this->assertNotSame('', $this->input['from']);
		$this->assertNotSame('', $this->input['to']);
		$this->assertSame('date', $this->input['field']);
		$this->assertNotSame([], $result['groups']);
	}

	/**
	 * Two group fields or two metrics are refused before anything runs.
	 *
	 * @return void
	 */
	public function testMoreThanOneFieldOrMetricIsRefused(): void {
		$this->validator->expects($this->never())->method('validate');
		$this->runner->expects($this->never())->method('runAdhocByRef');
		$series = $this->series([]);
		$fields = $series->reportSeries(
			run: $this->aggregationRun(),
			spec: $this->spec(['a', 'b'], [['metric' => 'count', 'field' => null]]),
			interval: 'month'
		);
		$this->assertInstanceOf(JSONResponse::class, $fields);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $fields->getStatus());
		$this->assertSame(['error' => 'a time series takes one date field in `groupBy` and one metric'], $fields->getData());
		$metrics = $series->reportSeries(
			run: $this->aggregationRun(),
			spec: $this->spec(['a'], [['metric' => 'count', 'field' => null], ['metric' => 'sum', 'field' => 'x']]),
			interval: 'month'
		);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $metrics->getStatus());
	}

	/**
	 * A validation failure comes back as the error response, without running.
	 *
	 * @return void
	 */
	public function testAValidationFailureIsReturned(): void {
		$this->validator->method('validate')->willThrowException(new InvalidArgumentException('bad interval'));
		$this->runner->expects($this->never())->method('runAdhocByRef');
		$result = $this->series(['from' => '2026-01-01', 'to' => '2026-02-01'])->reportSeries(
			run: $this->aggregationRun(),
			spec: $this->spec(['date'], [['metric' => 'count', 'field' => null]]),
			interval: 'fortnight'
		);
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(['error' => 'bad interval'], $result->getData());
	}
}
