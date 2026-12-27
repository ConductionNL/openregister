<?php

/**
 * Bounds a caller, binds it to its addresses, and records what it called.
 *
 * THE ORDER MATTERS AND IS NOT ARBITRARY.
 *
 *  1. The address binding, first. A call from an address the caller is not
 *     bound to should not consume that caller's rate budget: otherwise anyone
 *     who learns a uid can exhaust a legitimate integration's ceiling from
 *     anywhere in the world, turning an access control into a denial of
 *     service against the person it protects.
 *  2. The ceiling, second, on the calls that survive the binding.
 *  3. The record, last and only for calls that are actually served, because a
 *     record of refusals is a record of an attack, not of an integration, and
 *     the two answer different questions. An administrator reading "who still
 *     calls the deprecated endpoint" must not find a row for a caller whose
 *     every call was refused.
 *
 * 🔴 NOTHING HERE FAILS A CALL EXCEPT A DELIBERATE REFUSAL. The recorder
 * swallows, the limiter fails open, and the address binding only refuses when
 * an administrator has actually bound that caller. An instance that has
 * configured none of this behaves exactly as it did before.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use Exception;
use OCA\OpenRegister\Middleware\Exception\CallerRefusedException;
use OCA\OpenRegister\Middleware\Exception\CeilingBreach;
use OCA\OpenRegister\Service\ApiCaller\ApiCallObservation;
use OCA\OpenRegister\Service\ApiCaller\ApiClientName;
use OCA\OpenRegister\Service\ApiCaller\CallerPolicyInterface;
use OCA\OpenRegister\Service\ApiCaller\CallerRateLimiterInterface;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCA\OpenRegister\Middleware\Support\ApiCallerServices;

/**
 * Applies the per-caller bounds and writes the caller record.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 * Reason: `CallerRefusedException::overCeiling()` and `::wrongAddress()` are
 *         named constructors, the same factory pattern phpmd's StaticAccess
 *         rule cannot tell apart from a hidden dependency.
 */
class ApiCallerMiddleware extends Middleware {

	/**
	 * The path fragment that marks a request as part of the API surface.
	 *
	 * @var string
	 */
	private const API_PATH_MARKER = '/api/';

	/**
	 * The version that answered this request, resolved once in beforeController.
	 *
	 * Held rather than re-negotiated in afterController because negotiating
	 * twice would read the catalogue twice for one call, and because a record
	 * naming a different version than the response header did would be a record
	 * nobody could reconcile.
	 *
	 * @var string|null
	 */
	private ?string $servedVersion = null;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param ApiCallerServices $services Call recorder and version negotiator.
	 * @param CallerRateLimiterInterface $limiter Applies the administered ceiling.
	 * @param CallerPolicyInterface $policy Resolves the address binding.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ApiCallerServices $services,
		private readonly CallerRateLimiterInterface $limiter,
		private readonly CallerPolicyInterface $policy,
	) {
	}//end __construct()

	/**
	 * Refuse a caller off its address list or over its ceiling.
	 *
	 * @param mixed $controller The controller being dispatched.
	 * @param string $methodName The method being dispatched.
	 *
	 * @return void
	 *
	 * @throws CallerRefusedException When the caller is bounded out.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	#[\Override]
	public function beforeController($controller, $methodName): void {
		$this->servedVersion = null;
		if ($this->isApiRequest() === false) {
			return;
		}

		$this->refuseOutOfBounds(principal: $this->services->recorder->principal());
		$this->servedVersion = $this->services->negotiator->negotiate(request: $this->request)->answeringVersion()?->identifier();

	}//end beforeController()

	/**
	 * Record the call that was served.
	 *
	 * @param mixed $controller The controller that ran.
	 * @param string $methodName The method that ran.
	 * @param Response $response The response.
	 *
	 * @return Response The response, unchanged.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		$this->recordServedCall();
		return $response;

	}//end afterController()

	/**
	 * Write the caller record of a call this middleware saw being served.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	private function recordServedCall(): void {
		if ($this->servedVersion === null) {
			return;
		}

		$path = $this->request->getPathInfo();
		if (is_string($path) === false || $path === '') {
			return;
		}

		$this->services->recorder->recordCall(call: $this->observation(path: $path, apiVersion: $this->servedVersion));

	}//end recordServedCall()

	/**
	 * The caller record of this request: its path, method, the API version served and the client's name.
	 *
	 * @param string $path       The request path.
	 * @param string $apiVersion The API version that served it.
	 *
	 * @return ApiCallObservation The record to write.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	private function observation(string $path, string $apiVersion): ApiCallObservation {
		return new ApiCallObservation(
			path: $path,
			method: $this->request->getMethod(),
			apiVersion: $apiVersion,
			client: ApiClientName::fromUserAgent(userAgent: (string)$this->request->getHeader('User-Agent')),
		);

	}//end observation()

	/**
	 * Turn a refusal into its response; re-throw anything else.
	 *
	 * @param mixed $controller The controller being dispatched.
	 * @param string $methodName The method being dispatched.
	 * @param Exception $exception The thrown exception.
	 *
	 * @return Response The refusal.
	 *
	 * @throws Exception The passed-in exception when it is not ours to handle.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	#[\Override]
	public function afterException($controller, $methodName, Exception $exception): Response {
		return $this->refusalResponse(exception: $exception);

	}//end afterException()

	/**
	 * The response of a CallerRefusedException; anything else is re-thrown.
	 *
	 * @param Exception $exception The thrown exception.
	 *
	 * @return Response The refusal.
	 *
	 * @throws Exception The passed-in exception when it is not ours to handle.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	private function refusalResponse(Exception $exception): Response {
		if ($exception instanceof CallerRefusedException) {
			return $exception->toResponse();
		}

		throw $exception;

	}//end refusalResponse()

	/**
	 * Refuse a caller calling from off its address list, or over its ceiling.
	 *
	 * @param string $principal The caller.
	 *
	 * @return void
	 *
	 * @throws CallerRefusedException When the caller is bounded out.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	private function refuseOutOfBounds(string $principal): void {
		// The binding first: a call from the wrong address must not spend the
		// budget of the caller it is impersonating.
		if ($this->policy->allowsAddress(principal: $principal, address: $this->request->getRemoteAddress()) === false) {
			throw CallerRefusedException::wrongAddress();
		}

		$this->refuseOverLimit(principal: $principal);

	}//end refuseOutOfBounds()

	/**
	 * Spend one call of the caller's budget, and refuse a caller over its administered ceiling.
	 *
	 * @param string $principal The caller.
	 *
	 * @return void
	 *
	 * @throws CallerRefusedException When the caller is over its ceiling.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	private function refuseOverLimit(string $principal): void {
		$now = time();
		$outcome = $this->limiter->consume(principal: $principal, now: $now);
		if ($outcome === null || $outcome['allowed'] !== false) {
			return;
		}

		throw CallerRefusedException::overCeiling(
			breach: new CeilingBreach(
				limit: $outcome['limit'],
				windowSeconds: $this->windowSeconds(principal: $principal),
				resetAt: $outcome['resetAt'],
				now: $now,
			)
		);

	}//end refuseOverLimit()

	/**
	 * The window of the caller's administered ceiling, in seconds; 60 when the ceiling names none.
	 *
	 * @param string $principal The caller.
	 *
	 * @return int The window.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	private function windowSeconds(string $principal): int {
		return (int)($this->policy->limitFor(principal: $principal)['windowSeconds'] ?? 60);

	}//end windowSeconds()

	/**
	 * Whether the current request is part of the API surface.
	 *
	 * @return bool True when the request path names an API route.
	 */
	private function isApiRequest(): bool {
		$path = $this->request->getPathInfo();
		if (is_string($path) === false || $path === '') {
			return false;
		}

		return str_contains($path, self::API_PATH_MARKER);

	}//end isApiRequest()
}//end class
