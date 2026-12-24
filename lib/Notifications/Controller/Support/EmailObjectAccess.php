<?php

/**
 * OpenRegister email object access
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * The object an email link request names, read through RBAC, and the caller's update right on it.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class EmailObjectAccess {
	/**
	 * Take the object and permission services of the API.
	 *
	 * @param ObjectOperationsInterface $objectService The object operations.
	 * @param ObjectAccessInterface     $permissions   Answers the object update right.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly ObjectAccessInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Validate that the object exists and return it.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return ObjectEntity|null The object or null
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 */
	public function readable(ObjectRef $ref): ?ObjectEntity {
		$this->objectService->setRegister($ref->register);
		$this->objectService->setSchema($ref->schema);
		$this->objectService->setObject($ref->id);

		return $this->objectService->getObject();
	}//end readable()

	/**
	 * Whether the caller holds the `update` right editing the object requires.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when they do; false too when the schema cannot be read.
	 */
	public function mayUpdate(ObjectEntity $object): bool {
		$schema = $this->objectService->getCurrentSchemaEntity();
		if ($schema === null) {
			return false;
		}

		$ask = (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: null, objectOwner: $object->getOwner());
		return $this->permissions->hasPermission(ask: $ask->about(object: $object, register: null));
	}//end mayUpdate()
}//end class
