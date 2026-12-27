<?php

/**
 * Applies the `portal` property key to the objects API for a caller acting on behalf of a portal subject.
 *
 * A request that carries `X-Portal-Subject` is made on behalf of a resident.
 * For it, a read leaves out every property whose `portal` is `none` or absent,
 * and a write that would change a property whose `portal` is not `edit` is
 * refused with 403, naming the properties, before the controller writes
 * anything. A request without the header is not touched.
 *
 * The header's mere presence switches the rules on, verified or not: they only
 * ever take away (fewer properties shown, fewer writes allowed), so a header
 * nobody could verify cannot buy a caller more than it had without it. Who the
 * subject is, and what it may reach, stays the job of the routes that verify
 * the assertion.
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
 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use Exception;
use OCA\OpenRegister\Exception\PortalPropertyRefusedException;
use OCA\OpenRegister\Kernel\Contracts\PortalPropertyPolicyInterface;
use OCA\OpenRegister\Kernel\Contracts\PortalPropertyScopedControllerInterface;
use OCA\OpenRegister\Middleware\Support\PortalRouteValues;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;

/**
 * The portal rules on objects#index, #show, #create, #update and #patch.
 *
 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
 */
class PortalPropertyMiddleware extends Middleware {

	/**
	 * The header a portal sends with a request made on behalf of a resident.
	 *
	 * @var string
	 */
	public const HEADER = 'X-Portal-Subject';

	/**
	 * The calls whose answer is filtered: the reads, and the writes, which answer with the object they wrote.
	 *
	 * @var array<int, string>
	 */
	private const READS = ['index', 'show', 'create', 'update', 'patch'];

	/**
	 * The writes that are checked, and whether each replaces the object.
	 *
	 * @var array<string, bool>
	 */
	private const WRITES = ['create' => false, 'update' => true, 'patch' => false];

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request The request.
	 * @param PortalRouteValues             $route   Reads the route's schema, the sent values and the stored object.
	 * @param PortalPropertyPolicyInterface $policy  The portal rules.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PortalRouteValues $route,
		private readonly PortalPropertyPolicyInterface $policy,
	) {
	}//end __construct()

	/**
	 * Refuse a portal write that changes a property the portal may not change.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The method about to run.
	 *
	 * @return void
	 *
	 * @throws PortalPropertyRefusedException When the write changes such a property.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#scenario-the-resident-changes-only-what-they-may-change
	 */
	#[\Override]
	public function beforeController(Controller $controller, string $methodName): void {
		if ($this->applies(controller: $controller) === false || array_key_exists($methodName, self::WRITES) === false) {
			return;
		}

		$refused = $this->refusedFor(methodName: $methodName);
		if ($refused !== []) {
			throw new PortalPropertyRefusedException(properties: $refused);
		}
	}//end beforeController()

	/**
	 * The properties this write would change although the portal may not: a PUT replaces, any other write merges.
	 *
	 * @param string $methodName The controller method, a key of WRITES.
	 *
	 * @return array<int, string> The refused property names.
	 */
	private function refusedFor(string $methodName): array {
		$properties = $this->route->properties();
		$incoming   = $this->route->body();
		$existing   = $this->route->stored(methodName: $methodName);
		if (self::WRITES[$methodName] === true) {
			return $this->policy->refusedReplaceChanges(properties: $properties, incoming: $incoming, existing: $existing);
		}

		return $this->policy->refusedChanges(properties: $properties, incoming: $incoming, existing: $existing);
	}//end refusedFor()

	/**
	 * Leave the properties the portal may not see out of a portal read's answer.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The method that ran.
	 * @param Response   $response   Its answer.
	 *
	 * @return Response The answer, filtered for a portal read.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#scenario-an-internal-note-stays-off-the-portal
	 */
	#[\Override]
	public function afterController(Controller $controller, string $methodName, Response $response): Response {
		if ($this->isPortalRead(controller: $controller, methodName: $methodName) === false
			|| self::isSuccessfulJson(response: $response) === false
		) {
			return $response;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return $response;
		}

		// A schema that cannot be resolved shows nothing but the envelope.
		$response->setData($this->filtered(methodName: $methodName, data: $data, properties: $this->route->properties()));

		return $response;
	}//end afterController()

	/**
	 * Whether a call is a read on a controller the portal filter applies to.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The method that ran.
	 *
	 * @return bool True for a portal read.
	 */
	private function isPortalRead(Controller $controller, string $methodName): bool {
		return $this->applies(controller: $controller) === true && in_array($methodName, self::READS, true) === true;
	}//end isPortalRead()

	/**
	 * Whether an answer is a successful JSON answer.
	 *
	 * @param Response $response The answer.
	 *
	 * @return bool True for a 200 or 201 JSON answer.
	 *
	 * @phpstan-assert-if-true JSONResponse $response
	 * @psalm-assert-if-true JSONResponse $response
	 */
	private static function isSuccessfulJson(Response $response): bool {
		return ($response instanceof JSONResponse) === true
			&& in_array($response->getStatus(), [Http::STATUS_OK, Http::STATUS_CREATED], true) === true;
	}//end isSuccessfulJson()

	/**
	 * Answer a refused portal write with 403, naming the properties.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The method.
	 * @param Exception  $exception  What was thrown.
	 *
	 * @return Response The 403.
	 *
	 * @throws Exception Every other exception, untouched.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#scenario-the-resident-changes-only-what-they-may-change
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP Middleware::afterException().
	 */
	#[\Override]
	public function afterException(Controller $controller, string $methodName, Exception $exception): Response {
		if (($exception instanceof PortalPropertyRefusedException) === false) {
			throw $exception;
		}

		return new JSONResponse(
			data: [
				'error'      => 'portal-property-not-editable',
				'message'    => $exception->getMessage(),
				'properties' => $exception->getProperties(),
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end afterException()

	/**
	 * Whether the rules apply: an objects API call made on behalf of a portal subject.
	 *
	 * @param Controller $controller The controller.
	 *
	 * @return bool True for an objects controller with the header set.
	 */
	private function applies(Controller $controller): bool {
		return $controller instanceof PortalPropertyScopedControllerInterface && trim($this->request->getHeader(self::HEADER)) !== '';
	}//end applies()

	/**
	 * A read's answer without the properties the portal may not see.
	 *
	 * @param string               $methodName `index`, or a call that answers with one object.
	 * @param array<string, mixed> $data       The answer.
	 * @param array<string, mixed> $properties The route schema's property definitions.
	 *
	 * @return array<string, mixed> The filtered answer.
	 */
	private function filtered(string $methodName, array $data, array $properties): array {
		if ($methodName !== 'index') {
			return $this->policy->readable(properties: $properties, object: $data);
		}

		if (is_array($data['results'] ?? null) === false) {
			return $data;
		}

		foreach ($data['results'] as $index => $row) {
			if (is_array($row) === true) {
				$data['results'][$index] = $this->policy->readable(properties: $properties, object: $row);
			}
		}

		return $data;
	}//end filtered()
}//end class
