<?php

/**
 * OpenRegister VersionsController object lookup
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUserSession;
use Throwable;

/**
 * How VersionsController finds the caller and the object a route names, wired by DI autowiring.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsObjectLookup {
	/**
	 * Bundle the lookups.
	 *
	 * @param RegisterMapperInterface   $registers   Resolves the register.
	 * @param SchemaMapperInterface     $schemas     Resolves the schema.
	 * @param ObjectOperationsInterface $objects     Reads the object under the caller's RBAC.
	 * @param IUserSession              $userSession The caller.
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registers,
		public readonly SchemaMapperInterface $schemas,
		public readonly ObjectOperationsInterface $objects,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The object a versions route names, with its schema and the caller; null when it does not resolve.
	 *
	 * @param array{0: string, 1: string, 2: string} $route  Register, schema and object id.
	 * @param string                                 $caller The signed-in caller's user id.
	 *
	 * @return VersionsTarget|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function target(array $route, string $caller): ?VersionsTarget {
		$schemaEntity = null;
		try {
			$registerEntity = $this->registers->find(id: $route[0], _rbac: false, _multitenancy: false);
			$schemaEntity   = $this->schemas->find(id: $route[1], _rbac: false, _multitenancy: false);
			$options        = new ObjectFindOptions(register: $registerEntity, schema: $schemaEntity, render: false, audit: false);
			$object         = $this->objects->find(id: $route[2], options: $options);
		} catch (Throwable) {
			$object = null;
		}

		if (($object instanceof ObjectEntity) === false || $schemaEntity === null) {
			return null;
		}

		return new VersionsTarget(object: $object, schema: $schemaEntity, caller: $caller);
	}//end target()
}//end class
