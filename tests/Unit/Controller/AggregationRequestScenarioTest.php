<?php

/**
 * Scenario tests for the ad-hoc aggregation request refusals, through the real validator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A bad request is a 400 with a message, and the aggregation never runs.
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\AggregationController::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
class AggregationRequestScenarioTest extends TestCase {

	/**
	 * Send a timeseries request with the given query parameters over the meetings schema.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return \OCP\AppFramework\Http\JSONResponse
	 */
	private function request(array $params): \OCP\AppFramework\Http\JSONResponse {
		$schema = new Schema();
		$schema->setProperties([
			'status'      => ['type' => 'string'],
			'meetingDate' => ['type' => 'string', 'format' => 'date'],
			'created'     => ['type' => 'string', 'format' => 'date-time'],
		]);

		$runner = $this->createMock(AggregationRunner::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->expects($this->never())->method('runAdhocByRef');

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$controller = new AggregationController($request, new AggregationControllerServices($runner, new TimeseriesRequestValidator()));
		return $controller->timeseries('reg', 'meetings');
	}//end request()

	/**
	 * A field the schema does not declare is a 400 naming the field.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-unknown-field-is-rejected
	 * @e2e aggregation-api::unknown-field-is-rejected
	 *
	 * @return void
	 */
	public function testUnknownFieldIsRejected(): void {
		$response = $this->request(['field' => '__totally_made_up']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('__totally_made_up', $response->getData()['error']);
	}//end testUnknownFieldIsRejected()

	/**
	 * An HOUR interval on a date-only field is a 400 saying a date-time field is needed.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-sub-day-interval-against-date-only-field-is-rejected
	 * @e2e aggregation-api::sub-day-interval-against-date-only-field-is-rejected
	 *
	 * @return void
	 */
	public function testSubDayIntervalAgainstDateOnlyFieldIsRejected(): void {
		$response = $this->request(['field' => 'meetingDate', 'interval' => 'HOUR', 'from' => '2026-05-01', 'to' => '2026-05-22']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('requires a `date-time` field', $response->getData()['error']);
	}//end testSubDayIntervalAgainstDateOnlyFieldIsRejected()

	/**
	 * An interval without from and to is a 400.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-missing-from-to-when-interval-is-set
	 * @e2e aggregation-api::missing-from-to-when-interval-is-set
	 *
	 * @return void
	 */
	public function testMissingFromToWhenIntervalIsSet(): void {
		$response = $this->request(['field' => 'created', 'interval' => 'DAY']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('`from` and `to` are required', $response->getData()['error']);
	}//end testMissingFromToWhenIntervalIsSet()

	/**
	 * A sum without a metricField is a 400.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-non-count-metric-without-metricfield
	 * @e2e aggregation-api::non-count-metric-without-metricfield
	 *
	 * @return void
	 */
	public function testNonCountMetricWithoutMetricField(): void {
		$response = $this->request(['field' => 'status', 'metric' => 'sum']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('`metricField` is required', $response->getData()['error']);
	}//end testNonCountMetricWithoutMetricField()
}//end class
