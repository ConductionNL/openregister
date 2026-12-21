<?php

/**
 * Find the record and schema an emergency-access request is about.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Looks the record up WITHOUT the read check: the caller has no access yet, which is the point.
 *
 * The schema's declaration is checked first, so a schema that does not offer emergency
 * access is refused naming the schema before any record is looked up.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
class BreakGlassRecordFinder {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Finds the register.
	 * @param SchemaMapperInterface   $schemas   Finds the schema.
	 * @param MagicMapperInterface    $objects   Finds the record without the read check.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly MagicMapperInterface $objects,
	) {
	}//end __construct()

	/**
	 * Find the record and its schema.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $id       Record uuid.
	 *
	 * @return array{0: ObjectEntity, 1: Schema} The record and its schema.
	 *
	 * @throws NotAuthorizedException When the schema offers no emergency access.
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

		return [$object, $schemaEntity];
	}//end find()
}//end class
