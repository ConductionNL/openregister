<?php

/**
 * OpenRegister GraphReopenRight
 *
 * Whether the acting user may reopen a graph-mode object from its terminal state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\IUserSession;

/**
 * Asks the access guard whether the acting user holds the right a graph's reopen requires.
 *
 * An object without a readable schema may not be reopened.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class GraphReopenRight {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper      Resolves the object's schema.
	 * @param ObjectAccessInterface $permissionHandler The access guard.
	 * @param IUserSession          $userSession       The acting user.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly IUserSession $userSession
	) {
	}//end __construct()

	/**
	 * Whether the caller holds the action a reopen requires on this object; false without a schema.
	 *
	 * @param ObjectEntity $object   The object in a terminal state.
	 * @param string       $requires The action the reopen requires.
	 *
	 * @return bool True when the reopen may be offered.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function mayReopen(ObjectEntity $object, string $requires): bool {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $requires))
				->askedBy(userId: $this->userSession->getUser()?->getUID(), objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) !== false;
	}//end mayReopen()

	/**
	 * The object's schema, or null when it has none or it cannot be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || $schemaRef === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end loadSchema()
}//end class
