<?php

/**
 * AggregationController response header tests.
 *
 * Covers the `X-OR-Cache: hit|miss` response header surfaced for
 * downstream observability / reverse proxies. Closes the deferred
 * follow-up from `aggregations-backend-native` task 6.3.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/aggregations-backend-native/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Search\Controller\AggregationController;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AggregationController::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
class AggregationControllerTest extends TestCase {

	private AggregationController $controller;

	private AggregationRunner&MockObject $runner;

	private IRequest&MockObject $request;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->runner = $this->createMock(AggregationRunner::class);
		$validator = $this->createMock(TimeseriesRequestValidator::class);
		$this->controller = new AggregationController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices($this->runner, $validator)
		);
	}//end setUp()

	/**
	 * A miss verdict (no `cached` flag, or `cached: false`) surfaces
	 * `X-OR-Cache: miss`.
	 *
	 * @return void
	 */
	public function testHeaderMissOnFreshComputation(): void {
		$this->runner->method('run')->willReturn(
			[
				'metric' => 'count',
				'value' => 42,
				'backend' => 'postgres',
			]
		);

		$response = $this->controller->aggregate('reg', 'sch', 'totals');

		$this->assertSame('miss', $response->getHeaders()['X-OR-Cache'] ?? null);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testHeaderMissOnFreshComputation()

	/**
	 * A `cached: true` verdict surfaces `X-OR-Cache: hit`.
	 *
	 * @return void
	 */
	public function testHeaderHitOnCacheReplay(): void {
		$this->runner->method('run')->willReturn(
			[
				'metric' => 'count',
				'value' => 42,
				'backend' => 'postgres',
				'cached' => true,
			]
		);

		$response = $this->controller->aggregate('reg', 'sch', 'totals');

		$this->assertSame('hit', $response->getHeaders()['X-OR-Cache'] ?? null);
	}//end testHeaderHitOnCacheReplay()

	/**
	 * A 404 response (unknown aggregation) does not emit the cache
	 * header — the underlying lookup never reached the cache layer.
	 *
	 * @return void
	 */
	public function testNoHeaderOn404(): void {
		$this->runner->method('run')->willThrowException(new RuntimeException('unknown'));

		$response = $this->controller->aggregate('reg', 'sch', 'totals');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayNotHasKey('X-OR-Cache', $response->getHeaders());
	}//end testNoHeaderOn404()

	/**
	 * The caller's `period[from]` and `period[to]` reach the runner as the options' period.
	 *
	 * @spec openspec/changes/aggregation-period-binding/specs/aggregation-api/spec.md
	 *
	 * @return void
	 */
	public function testThePeriodTheCallerPicksReachesTheRunner(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default=null): mixed => ($name === 'period') ? ['from' => '2026-01-01', 'to' => '2026-04-01'] : $default
		);
		$sent = null;
		$this->runner->method('run')->willReturnCallback(
			function ($ref, $options=null) use (&$sent): array {
				$sent = $options;
				return ['metric' => 'count', 'value' => 1, 'backend' => 'postgres'];
			}
		);

		$response = $this->controller->aggregate('reg', 'sch', 'inPeriod');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['from' => '2026-01-01', 'to' => '2026-04-01'], $sent?->period);
	}//end testThePeriodTheCallerPicksReachesTheRunner()

	/**
	 * A period bound the runner refuses is a 400 naming it, not a 404 or a 403.
	 *
	 * @spec openspec/changes/aggregation-period-binding/specs/aggregation-api/spec.md
	 *
	 * @return void
	 */
	public function testAnInvalidPeriodBoundIsABadRequest(): void {
		$this->runner->method('run')->willThrowException(new \InvalidArgumentException('period.from must be an ISO-8601 date'));

		$response = $this->controller->aggregate('reg', 'sch', 'totals');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('period.from', (string)($response->getData()['error'] ?? ''));
	}//end testAnInvalidPeriodBoundIsABadRequest()

	/**
	 * R08 / F04 contract: when the runner denies access by throwing
	 * `NotAuthorizedException`, the controller maps it to HTTP 403 and
	 * surfaces the message in the structured `error` body. Pinning this
	 * verdict guards against an accidental try/catch reorder silently
	 * flipping 403 → 404 (or 500) on a future refactor.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-forbidden-schema-returns-403
	 * @e2e aggregation-api::forbidden-schema-returns-403
	 *
	 * @return void
	 */
	public function testReturnsForbiddenWhenRunnerDeniesAccess(): void {
		$this->runner->method('run')->willThrowException(
			new NotAuthorizedException(message: 'You do not have permission to aggregate schema "sch".')
		);

		$response = $this->controller->aggregate('reg', 'sch', 'totals');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$body = $response->getData();
		$this->assertIsArray($body);
		$this->assertSame(
			'You do not have permission to aggregate schema "sch".',
			$body['error'] ?? null
		);
		// Cache header is for compute-success only, not for denial.
		$this->assertArrayNotHasKey('X-OR-Cache', $response->getHeaders());
	}//end testReturnsForbiddenWhenRunnerDeniesAccess()
}//end class
