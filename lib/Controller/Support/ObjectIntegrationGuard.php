<?php

/**
 * ObjectIntegrationGuard — the access checks in front of an object's integrations.
 *
 * Resolves the object an integration call is about through the object
 * service's RBAC boundary and answers the refusal (404 or 403) the
 * controller returns when the caller may not touch it.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Access guard of the per-object integrations API.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class ObjectIntegrationGuard {

	/**
	 * Resolves the target object through the object service's RBAC boundary.
	 *
	 * @var RelationsObjectLookup
	 */
	private readonly RelationsObjectLookup $lookup;

	/**
	 * The object the guard last resolved, for the caller that needs it.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $resolved = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService OpenRegister object service (RBAC boundary).
	 * @param SchemaMapperInterface     $schemaMapper  Schema loader (external-source detection).
	 * @param ObjectAccessInterface     $permissions   Answers the object update right for integration writes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ObjectAccessInterface $permissions,
	) {
		$this->lookup = new RelationsObjectLookup(objects: $objectService);
	}//end __construct()

	/**
	 * The object the last successful guard resolved.
	 *
	 * @return ObjectEntity|null The object, or null before a guard passed.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function object(): ?ObjectEntity {
		return $this->resolved;
	}//end object()

	/**
	 * The uuid of the object the guard resolved, which is what providers key their links on.
	 *
	 * The route id may be a uuid, a slug or a numeric id; only the resolved
	 * object's uuid matches the links a provider stored.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function uuid(): string {
		return (string)$this->resolved?->getUuid();
	}//end uuid()

	/**
	 * Whether the resolved schema is backed by an external object source (a DBAL virtual register).
	 *
	 * External-register objects live in an external database and carry no
	 * OR-native integration links; the integration providers resolve linked
	 * entities through a magic table that does not exist for them (a 500).
	 * The index endpoint short-circuits to an empty result for such schemas.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema   Schema slug or numeric id.
	 *
	 * @return bool True when the resolved schema declares an object source.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function isObjectSourced(string $register, string $schema): bool {
		try {
			$this->lookup->scope(register: $register, schema: $schema);
			// Plumbing read: only the schema's object source is read for an object operation, not returned to the reader (register-schema-read-rbac).
			$resolved = $this->schemaMapper->find(id: $this->objectService->getSchema(), _rbac: false);
		} catch (\Throwable) {
			return false;
		}

		return $resolved->getObjectSource() !== null;
	}//end isObjectSourced()

	/**
	 * Guard access to the target OpenRegister object before any integration dispatch.
	 *
	 * Without an OR-side authorization check any authenticated user could
	 * manage the integrations of an arbitrary object by id (IDOR). Resolving
	 * the object through the object service applies OR's register RBAC and
	 * multitenancy (ADR-022); an object the caller cannot read resolves to
	 * nothing and the request is refused with 404, so existence is not leaked.
	 *
	 * The lookup IS INSIDE THE TRY: it calls `objectMapper->find()`, which
	 * throws `DoesNotExistException` when nothing matches. Left outside, a
	 * request for an object that does not exist escaped as a 500 rather than
	 * the 404 promised here.
	 *
	 * @param ObjectLinkRoute $route Register, schema and object id.
	 *
	 * @return JSONResponse|null 404 response when access is denied, null when allowed.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function access(ObjectLinkRoute $route): ?JSONResponse {
		try {
			$object = $this->lookup->find(register: $route->register, schema: $route->schema, id: $route->id);
		} catch (\Throwable $e) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		if ($object === null || (string)$object->getUuid() === '') {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		$this->resolved = $object;

		return null;
	}//end access()

	/**
	 * Guard a write to the object's integrations: readable (404 otherwise) and updatable (403 otherwise).
	 *
	 * @param ObjectLinkRoute $route Register, schema and object id.
	 *
	 * @return JSONResponse|null The refusal, or null when the write may proceed.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function update(ObjectLinkRoute $route): ?JSONResponse {
		$denial = $this->access(route: $route);
		if ($denial !== null) {
			return $denial;
		}

		if ($this->mayUpdate() === true) {
			return null;
		}

		return new JSONResponse(['message' => 'You may not change this object, so you cannot change its integrations.'], Http::STATUS_FORBIDDEN);
	}//end update()

	/**
	 * Whether the caller holds the `update` right on the object the guard resolved.
	 *
	 * @return bool False when the schema does not resolve or the right is not held.
	 */
	private function mayUpdate(): bool {
		$schemaEntity = $this->objectService->getCurrentSchemaEntity();
		if ($schemaEntity === null) {
			return false;
		}

		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schemaEntity, action: 'update'))
				->askedBy(userId: null, objectOwner: $this->resolved?->getOwner())
				->about(object: $this->resolved, register: null)
		) === true;
	}//end mayUpdate()
}//end class
