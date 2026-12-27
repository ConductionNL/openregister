<?php

/**
 * OpenRegister object integration guard
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Guards the object an integration action works on.
 *
 * The integration endpoints receive an OpenRegister object id and forward it
 * to a pluggable provider. Without an OpenRegister-side check any signed-in
 * user could manage the integrations of an arbitrary object by id (IDOR).
 * This guard resolves the object through the object service, which applies
 * the register RBAC and multitenancy (ADR-022), and remembers the object it
 * resolved for the rest of the request.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
 */
final class ObjectIntegrationGuard {
	/**
	 * Resolves the target object through the object service's RBAC boundary.
	 *
	 * @var RelationsObjectLookup
	 */
	private RelationsObjectLookup $lookup;

	/**
	 * The object the access guard last resolved.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $guarded = null;

	/**
	 * Build the guard.
	 *
	 * @param ObjectOperationsInterface $objectService OpenRegister object service (RBAC boundary).
	 * @param SchemaMapperInterface     $schemaMapper  Schema loader (external-source detection).
	 * @param ObjectAccessInterface     $permissions   Answers the object update right for integration writes.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ObjectAccessInterface $permissions,
	) {
		$this->lookup = new RelationsObjectLookup(objects: $objectService);
	}//end __construct()

	/**
	 * Whether the schema is backed by an external object source (a DBAL
	 * virtual register), as opposed to an OpenRegister magic table.
	 *
	 * External-register objects live in an external database and carry no
	 * OpenRegister integration links; the providers resolve linked entities
	 * through the magic table, which does not exist for an external register
	 * (a 500). The index endpoint answers an empty result for such schemas.
	 *
	 * @param string $register Register slug or numeric id.
	 * @param string $schema   Schema slug or numeric id.
	 *
	 * @return bool True when the resolved schema declares an object source.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function isObjectSourced(string $register, string $schema): bool {
		try {
			$this->lookup->scope(register: $register, schema: $schema);
			$resolved = $this->schemaMapper->find($this->objectService->getSchema());
		} catch (\Throwable) {
			return false;
		}

		return $resolved->getObjectSource() !== null;
	}//end isObjectSourced()

	/**
	 * Guard read access to the target object.
	 *
	 * The lookup sits inside the try on purpose: it calls the object mapper's
	 * find, which throws when nothing matches. An object the caller cannot
	 * read, or that does not exist, is refused with 404, so existence is not
	 * leaked.
	 *
	 * @param ObjectLinkRoute $route Register, schema and object id from the route.
	 *
	 * @return JSONResponse|null 404 response when access is denied, null when allowed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function access(ObjectLinkRoute $route): ?JSONResponse {
		try {
			$object = $this->lookup->find(register: $route->register, schema: $route->schema, id: $route->id);
		} catch (\Throwable) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		if ($object === null || (string)$object->getUuid() === '') {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		$this->guarded = $object;

		return null;
	}//end access()

	/**
	 * Guard a write to the object's integrations: the object must be readable
	 * (404 otherwise) and the caller must hold the `update` right editing the
	 * object requires (403 otherwise).
	 *
	 * @param ObjectLinkRoute $route Register, schema and object id from the route.
	 *
	 * @return JSONResponse|null The refusal, or null when the write may proceed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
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
	 * The object the guard last resolved, or null before a successful guard.
	 *
	 * @return ObjectEntity|null The guarded object.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function object(): ?ObjectEntity {
		return $this->guarded;
	}//end object()

	/**
	 * The object a provider is asked about: the route's register and schema
	 * with the guarded uuid. The route id may be a uuid, a slug or a numeric
	 * id; only the resolved object's uuid matches the links a provider stored.
	 *
	 * @param ObjectIntegrationRoute $route The route of the action.
	 *
	 * @return ObjectRef The reference the providers key their links on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function ref(ObjectIntegrationRoute $route): ObjectRef {
		return new ObjectRef(register: $route->register, schema: $route->schema, id: (string)$this->guarded?->getUuid());
	}//end ref()

	/**
	 * Whether the caller holds the `update` right on the guarded object.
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
				->askedBy(userId: null, objectOwner: $this->guarded?->getOwner())
				->about(object: $this->guarded, register: null)
		) === true;
	}//end mayUpdate()
}//end class
