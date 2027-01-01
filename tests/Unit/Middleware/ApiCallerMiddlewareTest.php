<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ApiCallerMiddleware;
use OCA\OpenRegister\Middleware\Support\ApiCallerServices;
use OCA\OpenRegister\Service\ApiCaller\ApiCallObservation;
use OCA\OpenRegister\Service\ApiCaller\ApiCallRecorder;
use OCA\OpenRegister\Service\ApiCaller\CallerPolicy;
use OCA\OpenRegister\Middleware\Exception\CallerRefusedException;
use OCA\OpenRegister\Service\ApiCaller\CallerRateLimiter;
use OCA\OpenRegister\Service\ApiVersion\ApiVersion;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionLifecycle;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiation;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The caller record names the official client library from the User-Agent
 * (api-client-libraries task 1.2).
 *
 * @spec openspec/changes/api-client-libraries/tasks.md#task-1.2
 */
final class ApiCallerMiddlewareTest extends TestCase {

	public function testATypescriptClientIsRecordedWithItsVersion(): void {
		$this->assertSame('openregister-client-ts/1.4.0', $this->recordedClient(userAgent: 'openregister-client-ts/1.4.0 (node 22.11.0)'));
	}

	public function testAPythonClientIsRecordedWithItsVersion(): void {
		$this->assertSame('openregister-client-python/2.0.1', $this->recordedClient(userAgent: 'openregister-client-python/2.0.1'));
	}

	public function testABrowserIsRecordedWithoutAClient(): void {
		$this->assertSame(
			'',
			$this->recordedClient(userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36')
		);
	}

	public function testTheRestOfTheObservationIsUnchanged(): void {
		$observation = $this->observe(userAgent: 'openregister-client-ts/1.4.0');

		$this->assertSame('/api/objects/zaken/zaak', $observation->path);
		$this->assertSame('GET', $observation->method);
		$this->assertSame('1', $observation->apiVersion);
	}

	/**
	 * A call carrying case data records who called and where, never the body.
	 *
	 * The caller record is read by administrators for months; a body kept in
	 * it would copy personal data out of the registers it was sent to.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#scenario-no-payload-is-kept
	 *
	 * @return void
	 */
	public function testACallsBodyIsNotKeptInTheCallerRecord(): void {
		$observation = $this->observe(
			userAgent: 'openregister-client-ts/1.4.0',
			method: 'POST',
			params: ['bsn' => '999993653', 'omschrijving' => 'Bezwaar tegen aanslag']
		);

		$this->assertSame(['path', 'method', 'apiVersion', 'moment', 'client'], array_keys(get_object_vars($observation)));
		$this->assertSame('POST', $observation->method);
		$this->assertSame('/api/objects/zaken/zaak', $observation->path);
		$this->assertStringNotContainsString('999993653', serialize($observation));
		$this->assertStringNotContainsString('Bezwaar', serialize($observation));
	}

	/**
	 * The client the middleware hands the recorder for one served call.
	 *
	 * @param string $userAgent The request's User-Agent.
	 *
	 * @return string The recorded client.
	 */
	private function recordedClient(string $userAgent): string {
		return $this->observe(userAgent: $userAgent)->client;
	}

	/**
	 * Serve one API call and return what was recorded.
	 *
	 * @param string $userAgent The request's User-Agent.
	 * @param string $method    The request's HTTP method.
	 * @param array  $params    The request's body parameters.
	 *
	 * @return ApiCallObservation The observation.
	 */
	private function observe(string $userAgent, string $method='GET', array $params=[]): ApiCallObservation {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('/api/objects/zaken/zaak');
		$request->method('getRemoteAddress')->willReturn('10.0.0.9');
		$request->method('getMethod')->willReturn($method);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => strtolower($name) === 'user-agent' ? $userAgent : '');

		$policy = $this->createMock(CallerPolicy::class);
		$policy->method('allowsAddress')->willReturn(true);
		$limiter = $this->createMock(CallerRateLimiter::class);
		$limiter->method('consume')->willReturn(null);

		$recorded = [];
		$recorder = $this->createMock(ApiCallRecorder::class);
		$recorder->method('principal')->willReturn('leverancier');
		$recorder->expects($this->once())->method('recordCall')->willReturnCallback(
			static function (ApiCallObservation $call) use (&$recorded): void {
				$recorded[] = $call;
			}
		);

		$negotiator = $this->createMock(ApiVersionsInterface::class);
		$served = new ApiVersion(id: '1', lifecycle: new ApiVersionLifecycle(status: ApiVersion::STATUS_SUPPORTED));
		$negotiator->method('negotiate')->willReturn(new ApiVersionNegotiation(null, $served, ApiVersionNegotiation::SOURCE_DEFAULT));

		$middleware = new ApiCallerMiddleware($request, new ApiCallerServices($recorder, $negotiator), $limiter, $policy);
		$middleware->beforeController(null, 'index');
		$response = new Response();
		$this->assertSame($response, $middleware->afterController(null, 'index', $response));

		return $recorded[0];
	}

	public function testARequestWithoutAPathIsNotAnApiCall(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('');

		$recorder = $this->createMock(ApiCallRecorder::class);
		$recorder->expects($this->never())->method('principal');
		$recorder->expects($this->never())->method('recordCall');
		$negotiator = $this->createMock(ApiVersionsInterface::class);
		$negotiator->expects($this->never())->method('negotiate');

		$middleware = new ApiCallerMiddleware(
			$request,
			new ApiCallerServices($recorder, $negotiator),
			$this->createMock(CallerRateLimiter::class),
			$this->createMock(CallerPolicy::class)
		);
		$middleware->beforeController(null, 'index');
		$response = new Response();
		$this->assertSame($response, $middleware->afterController(null, 'index', $response));
	}

	public function testAServedCallWhosePathIsGoneByTheEndIsNotRecorded(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturnOnConsecutiveCalls('/api/objects/zaken/zaak', '');
		$policy = $this->createMock(CallerPolicy::class);
		$policy->method('allowsAddress')->willReturn(true);
		$limiter = $this->createMock(CallerRateLimiter::class);
		$limiter->method('consume')->willReturn(null);

		$recorder = $this->createMock(ApiCallRecorder::class);
		$recorder->method('principal')->willReturn('leverancier');
		$recorder->expects($this->never())->method('recordCall');
		$negotiator = $this->createMock(ApiVersionsInterface::class);
		$served = new ApiVersion(id: '1', lifecycle: new ApiVersionLifecycle(status: ApiVersion::STATUS_SUPPORTED));
		$negotiator->expects($this->once())->method('negotiate')
			->willReturn(new ApiVersionNegotiation(null, $served, ApiVersionNegotiation::SOURCE_DEFAULT));

		$middleware = new ApiCallerMiddleware($request, new ApiCallerServices($recorder, $negotiator), $limiter, $policy);
		$middleware->beforeController(null, 'index');
		$response = new Response();
		$this->assertSame($response, $middleware->afterController(null, 'index', $response));
	}

	/**
	 * A caller over its ceiling is refused with 429, naming the window its ceiling sets, or 60 seconds when it sets none.
	 *
	 * @return void
	 */
	public function testACallerOverItsCeilingIsRefusedWithItsWindow(): void {
		$this->assertSame(3600, $this->overCeilingBody(ceiling: ['limit' => 5, 'windowSeconds' => 3600])['windowSeconds']);
		$body = $this->overCeilingBody(ceiling: null);
		$this->assertSame(60, $body['windowSeconds']);
		$this->assertSame(5, $body['limit']);
		$this->assertSame(0, $body['remaining']);
	}

	public function testACallerWithinItsCeilingPasses(): void {
		$limiter = $this->createMock(CallerRateLimiter::class);
		$limiter->method('consume')->willReturn(['allowed' => true, 'limit' => 5, 'remaining' => 4, 'resetAt' => time() + 60]);
		$policy = $this->createMock(CallerPolicy::class);
		$policy->method('allowsAddress')->willReturn(true);
		$policy->expects($this->never())->method('limitFor');

		$this->middlewareFor(limiter: $limiter, policy: $policy)->beforeController(null, 'index');
	}

	/**
	 * The refusal body of a call the limiter refuses, under the given ceiling.
	 *
	 * @param array|null $ceiling What the policy holds for the caller.
	 *
	 * @return array The refusal's JSON body.
	 */
	private function overCeilingBody(?array $ceiling): array {
		$limiter = $this->createMock(CallerRateLimiter::class);
		$limiter->method('consume')->willReturn(['allowed' => false, 'limit' => 5, 'remaining' => 0, 'resetAt' => time() + 60]);
		$policy = $this->createMock(CallerPolicy::class);
		$policy->method('allowsAddress')->willReturn(true);
		$policy->method('limitFor')->with('leverancier')->willReturn($ceiling);

		$middleware = $this->middlewareFor(limiter: $limiter, policy: $policy);
		try {
			$middleware->beforeController(null, 'index');
		} catch (CallerRefusedException $refused) {
			$response = $middleware->afterException(null, 'index', $refused);
			$this->assertSame(429, $response->getStatus());

			return $response->getData();
		}

		$this->fail('A caller over its ceiling must be refused.');
	}

	/**
	 * A middleware over an API request from caller `leverancier`.
	 *
	 * @param CallerRateLimiter $limiter The limiter.
	 * @param CallerPolicy      $policy  The policy.
	 *
	 * @return ApiCallerMiddleware
	 */
	private function middlewareFor(CallerRateLimiter $limiter, CallerPolicy $policy): ApiCallerMiddleware {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('/api/objects/zaken/zaak');
		$request->method('getRemoteAddress')->willReturn('10.0.0.9');
		$recorder = $this->createMock(ApiCallRecorder::class);
		$recorder->method('principal')->willReturn('leverancier');

		return new ApiCallerMiddleware($request, new ApiCallerServices($recorder, $this->createMock(ApiVersionsInterface::class)), $limiter, $policy);
	}
}
