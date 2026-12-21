<?php

/**
 * The timeseries endpoint's refusals, through the controller and the real validator.
 *
 * Each case is a query string the aggregation-api spec names; the answer must be a
 * 400 with an `{error}` body, and the runner must never run.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md#requirement-the-rest-timeseries-endpoint-shall-validate-inputs-and-reject-malformed-requests
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\AggregationController;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \OCA\OpenRegister\Search\Controller\AggregationController
 */
class AggregationTimeseriesRefusalScenarioTest extends TestCase {

	/**
	 * Request the timeseries endpoint for a `meetings` schema with the given query.
	 *
	 * @param array<string, mixed> $query The query parameters.
	 *
	 * @return array{0: int, 1: mixed} The status and the body.
	 */
	private function timeseries(array $query): array {
		$schema = new Schema();
		$schema->setProperties(
			[
				'status' => ['type' => 'string'],
				'meetingDate' => ['type' => 'string', 'format' => 'date'],
				'created' => ['type' => 'string', 'format' => 'date-time'],
			]
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($query[$key] ?? $default)
		);
		$request->method('getParams')->willReturn($query);

		$runner = $this->createMock(AggregationRunner::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->expects($this->never())->method('runAdhocByRef');

		$response = (new AggregationController($request, new AggregationControllerServices($runner, new TimeseriesRequestValidator())))
			->timeseries('agenda', 'meetings');

		return [$response->getStatus(), $response->getData()];
	}//end timeseries()

	/**
	 * An unknown field is a 400 whose error names the field.
	 *
	 * @return void
	 */
	public function testAnUnknownFieldIsRefusedNamingIt(): void {
		[$status, $body] = $this->timeseries(['field' => '__totally_made_up']);

		self::assertSame(Http::STATUS_BAD_REQUEST, $status);
		self::assertStringContainsString('__totally_made_up', $body['error']);
	}//end testAnUnknownFieldIsRefusedNamingIt()

	/**
	 * An hourly interval over a date-only field is a 400 saying sub-day needs date-time.
	 *
	 * @return void
	 */
	public function testASubDayIntervalOnADateOnlyFieldIsRefused(): void {
		[$status, $body] = $this->timeseries(['field' => 'meetingDate', 'interval' => 'HOUR', 'from' => '2026-05-01T00:00:00Z', 'to' => '2026-05-02T00:00:00Z']);

		self::assertSame(Http::STATUS_BAD_REQUEST, $status);
		self::assertStringContainsString('sub-day interval', $body['error']);
		self::assertStringContainsString('`date-time` field', $body['error']);
	}//end testASubDayIntervalOnADateOnlyFieldIsRefused()

	/**
	 * An interval without from and to is a 400.
	 *
	 * @return void
	 */
	public function testAnIntervalWithoutItsBoundsIsRefused(): void {
		[$status, $body] = $this->timeseries(['field' => 'created', 'interval' => 'DAY']);

		self::assertSame(Http::STATUS_BAD_REQUEST, $status);
		self::assertSame('`from` and `to` are required when `interval` is set', $body['error']);
	}//end testAnIntervalWithoutItsBoundsIsRefused()

	/**
	 * A sum without a metricField is a 400.
	 *
	 * @return void
	 */
	public function testANonCountMetricWithoutAMetricFieldIsRefused(): void {
		[$status, $body] = $this->timeseries(['field' => 'status', 'metric' => 'sum']);

		self::assertSame(Http::STATUS_BAD_REQUEST, $status);
		self::assertSame('`metricField` is required when metric is "sum"', $body['error']);
	}//end testANonCountMetricWithoutAMetricFieldIsRefused()
}//end class
