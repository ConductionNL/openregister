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
use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Support\RelationsObjectLookup;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\Integration\IntegrationCreateRequest;
use OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker;
use OCA\OpenRegister\Service\Integration\PaginatedResults;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;

/**
 * Object-scoped integration sub-resource controller.
 */
class ObjectIntegrationsController extends Controller {
	/**
	 * Calls the integration's provider and turns its failures into answers.
	 *
	 * @var IntegrationDispatch
	 */
	private IntegrationDispatch $dispatcher;

	/**
	 * OpenRegister object service (RBAC boundary).
	 *
	 * @var ObjectOperationsInterface
	 */
	private ObjectOperationsInterface $objectService;

	/**
	 * Schema loader (external-source detection).
	 *
	 * @var SchemaMapperInterface
	 */
	private SchemaMapperInterface $schemaMapper;

	/**
	 * Internal/public filter for the timeline leaves.
	 *
	 * @var ObjectTimelineInterface
	 */
	private ObjectTimelineInterface $visibility;

	/**
	 * Answers the object update right for integration writes.
	 *
	 * @var ObjectAccessInterface
	 */
	private ObjectAccessInterface $permissions;

	/**
	 * Resolves the target object through the object service's RBAC boundary.
	 *
	 * @var RelationsObjectLookup
	 */
	private RelationsObjectLookup $lookup;

	/**
	 * Runs a create once per Idempotency-Key.
	 *
	 * @var IntegrationCreateIdempotency
	 */
	private IntegrationCreateIdempotency $idempotency;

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
		$this->objectService = $services->domain->objectService;
		$this->schemaMapper = $services->domain->schemaMapper;
		$this->visibility = $services->access->visibility;
		$this->permissions = $services->access->permissions;
		$this->idempotency = $services->idempotency;
		$this->lookup = new RelationsObjectLookup(objects: $services->domain->objectService);
	}//end __construct()

	/**
	 * The object the access guard last resolved, for the caller that needs it.
	 *
	 * @var \OCA\OpenRegister\Db\ObjectEntity|null
	 */
	private ?\OCA\OpenRegister\Db\ObjectEntity $guardedObject = null;

	/**
	 * Whether the currently-resolved schema is backed by an external object
	 * source (a DBAL virtual register), as opposed to an OpenRegister magic
	 * table.
	 *
	 * External-register objects live in an external database and carry no
	 * OR-native integration links; the integration providers resolve linked
	 * entities through the magic table, which does not exist for an external
	 * register (relation "oc_openregister_table_.." does not exist → 500). The
	 * index endpoint short-circuits to an empty result for such schemas so the
	 * detail page's integration tabs render cleanly instead of erroring.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema Schema slug or numeric id.
	 *
	 * @return bool True when the resolved schema declares an object source.
	 */
	private function isObjectSourcedSchema(string $register, string $schema): bool {
		try {
			$this->lookup->scope(register: $register, schema: $schema);
			$resolved = $this->schemaMapper->find($this->objectService->getSchema());
		} catch (\Throwable) {
			return false;
		}

		return $resolved->getObjectSource() !== null;
	}//end isObjectSourcedSchema()

	/**
	 * Guard access to the target OpenRegister object before any integration
	 * dispatch.
	 *
	 * The integration endpoints receive an OR object id ($id) and forward it to
	 * a pluggable provider. Without an OR-side authorization check any
	 * authenticated user could manage the integrations of an arbitrary object
	 * by id (IDOR). Resolving the object through ObjectService applies OR's
	 * register RBAC + multitenancy (ADR-022); an object the caller cannot read
	 * resolves to null and the request is refused with 404 (existence is not
	 * leaked).
	 *
	 * `setObject()` IS INSIDE THE TRY, and that is the whole point of the
	 * shape. It is not a setter: it calls `objectMapper->find()`, which throws
	 * `DoesNotExistException` when nothing matches. Left outside, a request for
	 * an object that does not exist escaped as a 500 — "Object not found in
	 * magic table" — rather than the 404 this method's own docblock promises.
	 * The `getObject()` call it guarded can only be reached once `setObject()`
	 * has already succeeded, so the catch was placed one line past the throw it
	 * needed to cover.
	 *
	 * @param ObjectLinkRoute $route Register slug or numeric id, schema slug or numeric id, and object uuid.
	 *
	 * @return JSONResponse|null 404 response when access is denied, null when allowed.
	 */
	private function guardObjectAccess(ObjectLinkRoute $route): ?JSONResponse {
		try {
			$object = $this->lookup->find(register: $route->register, schema: $route->schema, id: $route->id);
		} catch (\Throwable $e) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		if ($object === null || (string)$object->getUuid() === '') {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		$this->guardedObject = $object;

		return null;
	}//end guardObjectAccess()

	/**
	 * Guard a write to the object's integrations: the object must be readable
	 * (404 otherwise) and the caller must hold the `update` right editing the
	 * object requires (403 otherwise).
	 *
	 * @param ObjectLinkRoute $route Register slug or numeric id, schema slug or numeric id, and object uuid.
	 *
	 * @return JSONResponse|null The refusal, or null when the write may proceed.
	 */
	private function guardObjectUpdate(ObjectLinkRoute $route): ?JSONResponse {
		$denial = $this->guardObjectAccess(route: $route);
		if ($denial !== null) {
			return $denial;
		}

		if ($this->mayUpdateGuardedObject() === true) {
			return null;
		}

		return new JSONResponse(['message' => 'You may not change this object, so you cannot change its integrations.'], Http::STATUS_FORBIDDEN);
	}//end guardObjectUpdate()

	/**
	 * Whether the caller holds the `update` right on the object the guard resolved.
	 *
	 * @return bool False when the schema does not resolve or the right is not held.
	 */
	private function mayUpdateGuardedObject(): bool {
		$schemaEntity = $this->objectService->getCurrentSchemaEntity();
		if ($schemaEntity === null) {
			return false;
		}

		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schemaEntity, action: 'update'))
				->askedBy(userId: null, objectOwner: $this->guardedObject?->getOwner())
				->about(object: $this->guardedObject, register: null)
		) === true;
	}//end mayUpdateGuardedObject()

	/**
	 * The uuid of the object the guard resolved, which is what providers key their links on.
	 *
	 * The route id may be a uuid, a slug or a numeric id; only the resolved
	 * object's uuid matches the links a provider stored.
	 *
	 * @return string The uuid.
	 */
	private function guardedUuid(): string {
		return (string)$this->guardedObject?->getUuid();
	}//end guardedUuid()

	/**
	 * The object a provider is asked about: the route's register and schema with the guarded uuid.
	 *
	 * @param ObjectIntegrationRoute $route The route of the action.
	 *
	 * @return ObjectRef The reference the providers key their links on.
	 */
	private function guardedRef(ObjectIntegrationRoute $route): ObjectRef {
		return new ObjectRef(register: $route->register, schema: $route->schema, id: $this->guardedUuid());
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
		if ($this->isObjectSourcedSchema(register: $route->register, schema: $route->schema) === true) {
			return new JSONResponse(PaginatedResults::envelope([]));
		}

		return $this->guardObjectAccess(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => $this->listed(route: $route, provider: $provider)
		);
	}//end listing()

	/**
	 * What a provider listed for the guarded object, filtered for the caller, as the canonical envelope.
	 *
	 * A provider that declares extra top-level keys of its answer
	 * ({@see DeclaresListExtraKeys}) gets exactly those passed through,
	 * unchanged, next to the envelope; every other key is dropped as before.
	 *
	 * @param ObjectIntegrationRoute $route    The object and the integration listed.
	 * @param object                 $provider The provider that lists them.
	 *
	 * @return array<string, mixed> The `{items, total, nextCursor}` envelope, plus any declared extra keys.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-an-integration-may-declare-extra-top-level-keys-of-its-list-answer
	 */
	private function listed(ObjectIntegrationRoute $route, object $provider): array {
		$rows = (new IntegrationProviderInvoker())->list($provider, $this->guardedRef(route: $route), $this->collectFilters());
		$envelope = PaginatedResults::envelope(
			$this->applyTimelineVisibility(integrationId: $route->integrationId, rows: $rows)
		);
		if (($provider instanceof DeclaresListExtraKeys) === false) {
			return $envelope;
		}

		return array_merge(
			$envelope,
			PaginatedResults::extras(value: $rows, declared: $provider->listExtraKeys())
		);
	}//end listed()

	/**
	 * Keep a timeline leaf's rows on the side of the counter the caller belongs on.
	 *
	 * Only the leaves that render timeline entries are filtered, named on
	 * TimelineVisibilityService: every other leaf answers exactly as before. A
	 * caller without `update` on the object gets the public rows whatever it
	 * asked for, so dropping the query parameter is not a way around the flag.
	 *
	 * @param string $integrationId The leaf being listed.
	 * @param array<int,mixed> $rows The rows the provider returned.
	 *
	 * @return array<int,mixed> The rows the caller may see.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	private function applyTimelineVisibility(string $integrationId, array $rows): array {
		if ($this->visibility->isTimelineIntegration(integrationId: $integrationId) === false) {
			return $rows;
		}

		$requested = $this->request->getParam('visibility');
		if (is_string($requested) === false) {
			$requested = null;
		}

		return $this->visibility->filterRows(
			rows: $rows,
			filter: $this->visibility->effectiveFilter(object: $this->guardedObject, requested: $requested)
		);
	}//end applyTimelineVisibility()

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
		return $this->guardObjectAccess(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => (new IntegrationProviderInvoker())->get($provider, $this->guardedRef(route: $route), $entityId)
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
		return $this->guardObjectUpdate(route: $this->linkOf(route: $route)) ?? $this->createOnce(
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
		$payload  = $this->collectPayload();
		$replayed = false;
		$create   = function ($provider) use ($integrationId, $object, $payload, &$replayed): array {
			$result   = $this->idempotentCreate(provider: $provider, integrationId: $integrationId, object: $object, payload: $payload);
			$replayed = $result['replayed'];

			return $result['answer'];
		};
		$response = self::created(response: $this->dispatcher->dispatch(integrationId: $integrationId, callback: $create));

		$response->addHeader('Idempotent-Replayed', json_encode($replayed));

		return $response;
	}//end createOnce()

	/**
	 * Run the provider's create once per Idempotency-Key: a repeated key gets the remembered answer.
	 *
	 * @param \OCA\OpenRegister\Service\Integration\IntegrationProvider $provider      The resolved provider.
	 * @param string                                                     $integrationId Integration id.
	 * @param ObjectRef                                                  $object        The object.
	 * @param array<string, mixed>                                       $payload       The create payload.
	 *
	 * @return array{answer: array<mixed>, replayed: bool} The answer, and whether it was a remembered one.
	 */
	private function idempotentCreate($provider, string $integrationId, ObjectRef $object, array $payload): array {
		return $this->idempotency->run(
			request: new IntegrationCreateRequest(
				key: (string)$this->request->getHeader('Idempotency-Key'),
				integrationId: $integrationId,
				object: $object,
				payload: $payload
			),
			create: fn (): array => (new IntegrationProviderInvoker())->create($provider, $object, $payload)
		);
	}//end idempotentCreate()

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
		return $this->guardObjectUpdate(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatch(
			integrationId: $route->integrationId,
			callback: fn ($provider) => (new IntegrationProviderInvoker())->update(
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
		return $this->guardObjectUpdate(route: $this->linkOf(route: $route)) ?? $this->dispatcher->dispatchDelete(
			integrationId: $route->integrationId,
			callback: fn ($provider) => (new IntegrationProviderInvoker())->delete($provider, $this->guardedRef(route: $route), $entityId)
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
