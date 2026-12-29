<?php

/**
 * ObjectIntegrationsController — object-scoped sub-resource dispatch
 * through the pluggable integration registry.
 *
 * Endpoints:
 *   GET    /api/objects/{register}/{schema}/{id}/integrations/{integrationId}
 *   GET    /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
 *   POST   /api/objects/{register}/{schema}/{id}/integrations/{integrationId}
 *   PUT    /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
 *   DELETE /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
 *
 * The controller is intentionally thin: it resolves the integration
 * by id, forwards the call to the matching `IntegrationProvider`
 * method, and translates exceptions into HTTP shapes:
 *
 *   - `NotImplementedException`           -> 501 (per AD-22 / QueryTimeContract)
 *   - `ProviderUnavailableException`      -> 503 with `details.cause` payload
 *   - unknown integration id               -> 404
 *   - any other Throwable                  -> 500 with a generic message
 *
 * Additive endpoint — existing object sub-resource routes
 * (`/api/objects/{...}/files`, `/api/objects/{...}/notes`, ...) stay
 * exactly as they are. Tasks 18-22 of the umbrella eventually
 * consolidate the legacy routes onto this dispatch path.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\IntegrationDispatch;
use OCA\OpenRegister\Controller\Support\IntegrationProviderCalls;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationGuard;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Object-scoped integration sub-resource controller.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
class ObjectIntegrationsController extends Controller {
	/**
	 * Calls the integration's provider and turns its failures into answers.
	 *
	 * @var IntegrationDispatch
	 */
	private IntegrationDispatch $dispatcher;

	/**
	 * What the providers are asked: lists, reads, creates, updates and deletes.
	 *
	 * @var IntegrationProviderCalls
	 */
	private IntegrationProviderCalls $calls;

	/**
	 * The access checks in front of the object's integrations.
	 *
	 * @var ObjectIntegrationGuard
	 */
	private ObjectIntegrationGuard $guard;

	/**
	 * Constructor.
	 *
	 * @param IRequest                             $request  Current request.
	 * @param ObjectIntegrationsControllerServices $services The registry, object services, access checks and logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
	 */
	public function __construct(
		IRequest $request,
		ObjectIntegrationsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->dispatcher = new IntegrationDispatch(registry: $services->domain->registry, logger: $services->logger);
		$this->calls = new IntegrationProviderCalls(visibility: $services->access->visibility, idempotency: $services->idempotency);
		$this->guard = new ObjectIntegrationGuard(
			objectService: $services->domain->objectService,
			schemaMapper: $services->domain->schemaMapper,
			permissions: $services->access->permissions
		);
	}//end __construct()

	/**
	 * The object a provider is asked about: the route's register and schema with the guarded uuid.
	 *
	 * @param ObjectIntegrationRoute $route The route of the action.
	 *
	 * @return ObjectRef The reference the providers key their links on.
	 */
	private function guardedRef(ObjectIntegrationRoute $route): ObjectRef {
		return new ObjectRef(register: $route->register, schema: $route->schema, id: $this->guard->uuid());
	}//end guardedRef()

	/**
	 * The object the access guards resolve, as the route names it.
	 *
	 * @param ObjectIntegrationRoute $route The route of the action.
	 *
	 * @return ObjectLinkRoute Register, schema and object id from the route.
	 */
	private function linkOf(ObjectIntegrationRoute $route): ObjectLinkRoute {
		return new ObjectLinkRoute(register: $route->register, schema: $route->schema, id: $route->id);
	}//end linkOf()

	/**
	 * GET /api/objects/{register}/{schema}/{id}/integrations/{integrationId}
	 *
	 * Lists every linked thing the named integration exposes for the
	 * given object.
	 *
	 * The provider's `list()` return value is normalized into the
	 * canonical `{items, total, nextCursor}` envelope via
	 * {@see PaginatedResult::fromMixed()}. This is the backward-compatible
	 * normalization layer: a provider that returns a flat array yields
	 * `total = count(items)` and `nextCursor = null`; a provider that
	 * already returns an envelope (e.g. EmailProvider) is passed
	 * through with its real total and cursor preserved.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 * @param string $id Object uuid.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function index(string $register, string $schema, string $id, string $integrationId): JSONResponse {
		return $this->listing(route: new ObjectIntegrationRoute(register: $register, schema: $schema, id: $id, integrationId: $integrationId));
	}//end index()

	/**
	 * The index action for one route: an empty envelope for an object-sourced schema, else
	 * what the provider lists for the guarded object.
	 *
	 * @param ObjectIntegrationRoute $route The object and the integration.
	 *
	 * @return JSONResponse
	 */
	private function listing(ObjectIntegrationRoute $route): JSONResponse {
		// External (DBAL virtual) register objects have no OR-native integration
		// links; both the object load (setObject → MagicMapper) and the providers
		// resolve through a magic table that does not exist for an external
		// register (→ 500). Detect this BEFORE guardObjectAccess (whose setObject
		// would throw) and return an empty result so the detail page's integration
		// tabs render cleanly. The result is a constant empty set, so skipping the
		// per-object RBAC guard leaks nothing.
		if ($this->guard->isObjectSourced(register: $route->register, schema: $route->schema) === true) {
			return new JSONResponse($this->calls->emptyList());
		}

		return $this->guard->access(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => $this->listed(route: $route, provider: $provider)
		);
	}//end listing()

	/**
	 * What a provider listed for the guarded object, filtered for the caller, as the canonical envelope.
	 *
	 * @param ObjectIntegrationRoute $route    The object and the integration listed.
	 * @param object                 $provider The provider that lists them.
	 *
	 * @return array<string, mixed> The `{items, total, nextCursor}` envelope, plus any declared extra keys.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-an-integration-may-declare-extra-top-level-keys-of-its-list-answer
	 */
	private function listed(ObjectIntegrationRoute $route, object $provider): array {
		return $this->calls->list(
			provider: $provider,
			call: [
				'ref'           => $this->guardedRef(route: $route),
				'integrationId' => $route->integrationId,
				'filters'       => $this->collectFilters(),
				'object'        => $this->guard->object(),
				'requested'     => $this->requestedVisibility(),
			]
		);
	}//end listed()

	/**
	 * The `visibility` query parameter, when the caller sent it as a string.
	 *
	 * @return string|null The requested visibility, or null when absent or not a string.
	 */
	private function requestedVisibility(): ?string {
		$requested = $this->request->getParam('visibility');
		if (is_string($requested) === false) {
			return null;
		}

		return $requested;
	}//end requestedVisibility()

	/**
	 * GET /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
	 *
	 * Fetches one linked thing by id.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 * @param string $id Object uuid.
	 * @param string $integrationId Integration id.
	 * @param string $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function show(string $register, string $schema, string $id, string $integrationId, string $entityId): JSONResponse {
		return $this->showing(
			route: new ObjectIntegrationRoute(register: $register, schema: $schema, id: $id, integrationId: $integrationId),
			entityId: $entityId
		);
	}//end show()

	/**
	 * The show action for one route: the linked thing, once the object is readable.
	 *
	 * @param ObjectIntegrationRoute $route    The object and the integration.
	 * @param string                 $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 */
	private function showing(ObjectIntegrationRoute $route, string $entityId): JSONResponse {
		return $this->guard->access(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => $this->calls->get($provider, $this->guardedRef(route: $route), $entityId)
		);
	}//end showing()

	/**
	 * POST /api/objects/{register}/{schema}/{id}/integrations/{integrationId}
	 *
	 * Creates a new linked thing for the object. A create sent again under
	 * the same `Idempotency-Key` header gets the first answer and creates
	 * nothing (header `Idempotent-Replayed: true`, else `false`); a key that is taken by a
	 * running create, another user or another payload answers 409.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 * @param string $id Object uuid.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	#[NoAdminRequired]
	public function create(string $register, string $schema, string $id, string $integrationId): JSONResponse {
		return $this->creating(route: new ObjectIntegrationRoute(register: $register, schema: $schema, id: $id, integrationId: $integrationId));
	}//end create()

	/**
	 * The create action for one route: the create, once the caller may update the object.
	 *
	 * @param ObjectIntegrationRoute $route The object and the integration.
	 *
	 * @return JSONResponse
	 */
	private function creating(ObjectIntegrationRoute $route): JSONResponse {
		return $this->guard->update(route: $this->linkOf(route: $route)) ?? $this->createOnce(
			integrationId: $route->integrationId,
			object: $this->guardedRef(route: $route)
		);
	}//end creating()

	/**
	 * Run a create through its provider, once per Idempotency-Key when one is sent.
	 *
	 * Called only once the access guard allowed the call, so a replayed answer
	 * is never handed to somebody who may not update the object.
	 *
	 * @param string    $integrationId Integration id.
	 * @param ObjectRef $object        The object the linked thing is created on.
	 *
	 * @return JSONResponse 201 with the answer (`Idempotent-Replayed` says whether it was remembered), 409 for a taken key, or the failure's status.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private function createOnce(string $integrationId, ObjectRef $object): JSONResponse {
		$call     = $this->createCall(integrationId: $integrationId, object: $object);
		$replayed = false;
		$create   = function ($provider) use ($call, &$replayed): array {
			$result   = $this->calls->create(provider: $provider, call: $call);
			$replayed = $result['replayed'];

			return $result['answer'];
		};
		$response = self::created(response: $this->dispatcher->dispatch(integrationId: $integrationId, callback: $create));

		$response->addHeader('Idempotent-Replayed', json_encode($replayed));

		return $response;
	}//end createOnce()

	/**
	 * The arguments of one create call besides its provider: the integration, the object,
	 * the request's payload and its Idempotency-Key (empty when none was sent).
	 *
	 * @param string    $integrationId Integration id.
	 * @param ObjectRef $object        The object the linked thing is created on.
	 *
	 * @return array{integrationId: string, ref: ObjectRef, payload: array, key: string}
	 */
	private function createCall(string $integrationId, ObjectRef $object): array {
		return [
			'integrationId' => $integrationId,
			'ref'           => $object,
			'payload'       => $this->collectPayload(),
			'key'           => (string)$this->request->getHeader('Idempotency-Key'),
		];
	}//end createCall()

	/**
	 * PUT /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
	 *
	 * Updates a linked thing.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 * @param string $id Object uuid.
	 * @param string $integrationId Integration id.
	 * @param string $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function update(string $register, string $schema, string $id, string $integrationId, string $entityId): JSONResponse {
		return $this->updating(
			route: new ObjectIntegrationRoute(register: $register, schema: $schema, id: $id, integrationId: $integrationId),
			entityId: $entityId
		);
	}//end update()

	/**
	 * The update action for one route: the update, once the caller may update the object.
	 *
	 * @param ObjectIntegrationRoute $route    The object and the integration.
	 * @param string                 $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 */
	private function updating(ObjectIntegrationRoute $route, string $entityId): JSONResponse {
		return $this->guard->update(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => $this->calls->update(
				$provider,
				$this->guardedRef(route: $route),
				$entityId,
				$this->collectPayload()
			)
		);
	}//end updating()

	/**
	 * DELETE /api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}
	 *
	 * Deletes a linked thing.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 * @param string $id Object uuid.
	 * @param string $integrationId Integration id.
	 * @param string $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	#[NoAdminRequired]
	public function destroy(string $register, string $schema, string $id, string $integrationId, string $entityId): JSONResponse {
		return $this->destroying(
			route: new ObjectIntegrationRoute(register: $register, schema: $schema, id: $id, integrationId: $integrationId),
			entityId: $entityId
		);
	}//end destroy()

	/**
	 * The destroy action for one route: the delete, once the caller may update the object.
	 *
	 * @param ObjectIntegrationRoute $route    The object and the integration.
	 * @param string                 $entityId Linked-thing id.
	 *
	 * @return JSONResponse
	 */
	private function destroying(ObjectIntegrationRoute $route, string $entityId): JSONResponse {
		return $this->guard->update(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatchDelete(
			integrationId: $route->integrationId,
			callback: fn ($provider) => $this->calls->delete($provider, $this->guardedRef(route: $route), $entityId)
		);
	}//end destroying()

	/**
	 * A successful dispatch answered as a creation (201); a failure keeps its own status.
	 *
	 * @param JSONResponse $response The dispatch's answer.
	 *
	 * @return JSONResponse The same answer, 201 when it succeeded.
	 */
	private static function created(JSONResponse $response): JSONResponse {
		if ($response->getStatus() === Http::STATUS_OK) {
			$response->setStatus(Http::STATUS_CREATED);
		}

		return $response;
	}//end created()

	/**
	 * Collect filter / pagination params from the request.
	 *
	 * @return array<string,mixed>
	 */
	private function collectFilters(): array {
		$filters = [];
		foreach ($this->request->getParams() as $key => $value) {
			if (in_array($key, ['register', 'schema', 'id', 'integrationId', 'entityId'], true) === true) {
				continue;
			}

			$filters[$key] = $value;
		}

		return $filters;
	}//end collectFilters()

	/**
	 * Collect the JSON body from the current POST/PUT request.
	 *
	 * @return array<string,mixed>
	 */
	private function collectPayload(): array {
		$raw = $this->request->getParams();
		unset($raw['register'], $raw['schema'], $raw['id'], $raw['integrationId'], $raw['entityId']);
		return $raw;
	}//end collectPayload()
}//end class
