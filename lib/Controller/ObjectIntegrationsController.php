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

use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Support\RelationsObjectLookup;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Service\Integration\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\Integration\IntegrationCreateRequest;
use OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker;
use OCA\OpenRegister\Service\Integration\PaginatedResults;
use OCA\OpenRegister\Service\Integration\QueryTimeContract;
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
use Psr\Log\LoggerInterface;

/**
 * Object-scoped integration sub-resource controller.
 */
class ObjectIntegrationsController extends Controller {
	/**
	 * Integration registry.
	 *
	 * @var IntegrationCatalogueInterface
	 */
	private IntegrationCatalogueInterface $registry;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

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
		$this->registry = $services->domain->registry;
		$this->objectService = $services->domain->objectService;
		$this->schemaMapper = $services->domain->schemaMapper;
		$this->visibility = $services->access->visibility;
		$this->permissions = $services->access->permissions;
		$this->logger = $services->logger;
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
	 * Whether a provider failure means "no such linked thing" (an exception carrying code 404).
	 *
	 * @param \Throwable $exception The failure.
	 *
	 * @return bool True for a not-found.
	 */
	private static function isNotFound(\Throwable $exception): bool {
		return $exception instanceof \Exception && $exception->getCode() === Http::STATUS_NOT_FOUND;
	}//end isNotFound()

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

		return $this->guardObjectAccess(route: $this->linkOf(route: $route)) ?? $this->dispatch(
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
		return $this->guardObjectAccess(route: $this->linkOf(route: $route)) ?? $this->dispatch(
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
		$payload = $this->collectPayload();
		$replayed = false;
		$response = self::created(
			response: $this->dispatch(
				integrationId: $integrationId,
				callback: function ($provider) use ($integrationId, $object, $payload, &$replayed): array {
					$result = $this->idempotency->run(
						request: new IntegrationCreateRequest(
							key: (string)$this->request->getHeader('Idempotency-Key'),
							integrationId: $integrationId,
							object: $object,
							payload: $payload
						),
						create: fn (): array => (new IntegrationProviderInvoker())->create($provider, $object, $payload)
					);
					$replayed = $result['replayed'];

					return $result['answer'];
				}
			)
		);

		$response->addHeader('Idempotent-Replayed', json_encode($replayed));

		return $response;
	}//end createOnce()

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
		return $this->guardObjectUpdate(route: $this->linkOf(route: $route)) ?? $this->dispatch(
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
		return $this->guardObjectUpdate(route: $this->linkOf(route: $route)) ?? $this->dispatchDelete(
			integrationId: $route->integrationId,
			callback: fn ($provider) => (new IntegrationProviderInvoker())->delete($provider, $this->guardedRef(route: $route), $entityId)
		);
	}//end destroying()

	/**
	 * Dispatch a delete: 204 when the provider deleted, the failure's status otherwise.
	 *
	 * Unlike dispatch(), an invalid argument is not a 400 here: every failure
	 * is answered by respondThrown(), as the delete endpoint always has.
	 *
	 * @param string   $integrationId Integration id.
	 * @param callable $callback      Function that receives the resolved provider and deletes.
	 *
	 * @return JSONResponse
	 */
	private function dispatchDelete(string $integrationId, callable $callback): JSONResponse {
		try {
			$callback($this->resolveProvider(integrationId: $integrationId));
			return new JSONResponse(null, Http::STATUS_NO_CONTENT);
		} catch (\Throwable $e) {
			return $this->respondThrown(exception: $e, integrationId: $integrationId);
		}
	}//end dispatchDelete()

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
	 * Shared dispatch helper for the non-DELETE methods.
	 *
	 * Called only once the access guard allowed the call (`guard ?? dispatch`),
	 * so the access check always comes before any provider call.
	 *
	 * @param string $integrationId Integration id.
	 * @param callable $callback Function that receives the resolved
	 *                           provider and returns the response body.
	 *
	 * @return JSONResponse 200 with the body, or the failure's status.
	 */
	private function dispatch(string $integrationId, callable $callback): JSONResponse {
		try {
			$provider = $this->resolveProvider(integrationId: $integrationId);
			$body = $callback($provider);
			return new JSONResponse($body, Http::STATUS_OK);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (IdempotencyConflictException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\Throwable $e) {
			return $this->respondThrown(exception: $e, integrationId: $integrationId);
		}
	}//end dispatch()

	/**
	 * A provider call that threw, as its response: 501 or 404 for an unsupported or unknown
	 * integration, 403 for a provider refusal, 503 for an unavailable provider, 404 or 500 for any other failure.
	 *
	 * @param \Throwable $exception     The failure.
	 * @param string     $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondThrown(\Throwable $exception, string $integrationId): JSONResponse {
		if ($exception instanceof NotImplementedException) {
			return $this->respondNotImplemented(exception: $exception, integrationId: $integrationId);
		}

		if ($exception instanceof ProviderUnavailableException) {
			return $this->respondUnavailable(exception: $exception);
		}

		return $this->respondFailure(exception: $exception, integrationId: $integrationId);
	}//end respondThrown()

	/**
	 * Resolve the named integration or throw an HttpException-ish
	 * 404 response via NotImplementedException-shaped fallback.
	 *
	 * @param string $integrationId Integration id.
	 *
	 * @return \OCA\OpenRegister\Service\Integration\IntegrationProvider
	 *
	 * @throws NotImplementedException When the id is not registered —
	 *                                 chosen for symmetry with the
	 *                                 query-time contract.
	 */
	private function resolveProvider(string $integrationId) {
		$provider = $this->registry->get($integrationId);
		if ($provider === null) {
			$registered = $this->registry->listIds();
			sort($registered);
			$hint = '(no providers registered)';
			if ($registered !== []) {
				$hint = implode(', ', $registered);
			}

			throw new NotImplementedException(
				message: sprintf("Integration '%s' is not registered. Registered: %s", $integrationId, $hint)
			);
		}

		return $provider;
	}//end resolveProvider()

	/**
	 * Translate `NotImplementedException` to the 501 envelope shape
	 * documented in QueryTimeContract::buildHttpBody().
	 *
	 * @param NotImplementedException $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QueryTimeContract is a final utility/value
	 *   class with only static constants and a static factory method; it has no
	 *   instance state and is not registered in the DI container, so injection
	 *   would require a needless wrapper class.
	 */
	private function respondNotImplemented(NotImplementedException $exception, string $integrationId): JSONResponse {
		$registered = $this->registry->get($integrationId);
		if ($registered === null) {
			// "Integration not registered" semantically belongs to 404
			// rather than 501. The QueryTimeContract envelope is only
			// the right shape when the integration EXISTS but doesn't
			// support the requested operation.
			return new JSONResponse(
				['message' => $exception->getMessage()],
				Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(
			QueryTimeContract::buildHttpBody($exception, $integrationId),
			QueryTimeContract::HTTP_NOT_IMPLEMENTED
		);
	}//end respondNotImplemented()

	/**
	 * Translate `ProviderUnavailableException` to its envelope carrying the
	 * documented cause payload (AD-23): 403 when the provider refused the
	 * caller (cause `provider-auth`, the upstream answered 401 or 403), so
	 * "you may not see this" stays apart from "the service is down"; 503
	 * for every other cause.
	 *
	 * @param ProviderUnavailableException $exception Exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
	 */
	private function respondUnavailable(ProviderUnavailableException $exception): JSONResponse {
		$status = Http::STATUS_SERVICE_UNAVAILABLE;
		if ($exception->getCause() === ProviderUnavailableException::CAUSE_PROVIDER_AUTH) {
			$status = Http::STATUS_FORBIDDEN;
		}

		return new JSONResponse(
			[
				'message' => $exception->getMessage(),
				'code' => $status,
				'details' => $exception->getDetails(),
			],
			$status
		);
	}//end respondUnavailable()

	/**
	 * A provider failure as a response: 404 for a linked thing that is not found, 500 otherwise.
	 *
	 * @param \Throwable $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondFailure(\Throwable $exception, string $integrationId): JSONResponse {
		if (self::isNotFound(exception: $exception) === true) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->respondInternalError(exception: $exception, integrationId: $integrationId);
	}//end respondFailure()

	/**
	 * Translate any other throwable to a generic 500.
	 *
	 * Per ADR-005 the real exception is logged server-side; the
	 * client gets a static message.
	 *
	 * @param \Throwable $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondInternalError(\Throwable $exception, string $integrationId): JSONResponse {
		if ($exception->getCode() === Http::STATUS_NOT_FOUND) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}

		$this->logger->error(
			sprintf('[ObjectIntegrationsController] dispatch failed for %s', $integrationId),
			['exception' => $exception]
		);
		return new JSONResponse(
			['message' => 'Integration call failed'],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end respondInternalError()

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
