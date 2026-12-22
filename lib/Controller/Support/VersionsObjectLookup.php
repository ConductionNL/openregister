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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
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
	 * The signed-in caller's uid, or null when nobody is signed in.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function callerUid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end callerUid()

	/**
	 * The object, schema and caller a route names, or null when the object cannot be read.
	 *
	 * @param array{0: string, 1: string, 2: string} $route  Register, schema and object id.
	 * @param string                                 $caller The signed-in caller's uid.
	 *
	 * @return VersionsTarget|null
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function target(array $route, string $caller): ?VersionsTarget {
		$found = $this->readable(route: $route);
		if ($found === null) {
			return null;
		}

		return new VersionsTarget(object: $found[0], schema: $found[1], caller: $caller);
	}//end target()

	/**
	 * The object and schema a route names, or null when the object cannot be read.
	 *
	 * @param array{0: string, 1: string, 2: string} $route Register, schema and object id.
	 *
	 * @return array{0: ObjectEntity, 1: Schema}|null
	 */
	private function readable(array $route): ?array {
		try {
			$schema = $this->schemas->find(id: $route[1], _rbac: false, _multitenancy: false);
			$object = $this->objects->find(id: $route[2], options: $this->findOptions(route: $route, schema: $schema));
		} catch (Throwable) {
			return null;
		}

		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return [$object, $schema];
	}//end readable()

	/**
	 * How the route's object is read: its register and schema, rendered and audited as little as possible.
	 *
	 * @param array{0: string, 1: string, 2: string} $route  Register, schema and object id.
	 * @param Schema                                 $schema The route's schema.
	 *
	 * @return ObjectFindOptions
	 */
	private function findOptions(array $route, Schema $schema): ObjectFindOptions {
		$register = $this->registers->find(id: $route[0], _rbac: false, _multitenancy: false);

		return new ObjectFindOptions(register: $register, schema: $schema, render: false, audit: false);
	}//end findOptions()
}//end class
