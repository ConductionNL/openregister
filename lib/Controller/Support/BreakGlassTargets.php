<?php

/**
 * Find the record a break-glass request names, after the schema's declaration.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration;

/**
 * The declaration check first, then the record without the read check.
 *
 * The caller has no access yet, so a read check would answer 404 to exactly the
 * person the declaration is for. The schema's declaration is checked before any
 * record is looked up, so the lookup is no oracle on a schema that offers no
 * emergency access.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final class BreakGlassTargets {
	/**
	 * Bind the finders.
	 *
	 * @param RegisterMapperInterface $registers Finds the register.
	 * @param SchemaMapperInterface   $schemas   Finds the schema.
	 * @param MagicMapperInterface    $objects   Finds the record without the read check.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly MagicMapperInterface $objects,
	) {
	}//end __construct()

	/**
	 * Find the schema and the record a request names.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $id       Record uuid.
	 *
	 * @return array{object: ObjectEntity, schema: Schema} The record and its schema.
	 *
	 * @throws NotAuthorizedException When the schema declares no emergency access.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function find(string $register, string $schema, string $id): array {
		$schemaEntity = $this->schemas->find(id: $schema, _rbac: false, _multitenancy: false);
		if (BreakGlassDeclaration::fromSchema(schema: $schemaEntity) === null) {
			throw new NotAuthorizedException(
				message: 'Schema "' . ((string)($schemaEntity->getSlug() ?? $schemaEntity->getId())) . '" does not offer emergency access'
			);
		}

		$registerEntity = $this->registers->find(id: $register, _rbac: false, _multitenancy: false);
		$object         = $this->objects->find(identifier: $id, register: $registerEntity, schema: $schemaEntity, includeDeleted: false, _rbac: false);

		return ['object' => $object, 'schema' => $schemaEntity];
	}//end find()
}//end class
