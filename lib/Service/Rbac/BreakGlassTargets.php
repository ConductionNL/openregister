<?php

/**
 * Finds the schema and the record an emergency-access take is aimed at.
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
 * Looks things up without the read check: the caller has no access yet, which is the point.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
class BreakGlassTargets {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Finds the register.
	 * @param SchemaMapperInterface   $schemas   Finds the schema.
	 * @param MagicMapperInterface    $objects   Finds the record without the read check.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly MagicMapperInterface $objects,
	) {
	}//end __construct()

	/**
	 * The schema, when it declares emergency access.
	 *
	 * @param string $schema Schema slug or id.
	 *
	 * @return Schema The schema.
	 *
	 * @throws NotAuthorizedException When the schema does not offer emergency access.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function offeredSchema(string $schema): Schema {
		$entity = $this->schemas->find(id: $schema, _rbac: false, _multitenancy: false);
		if (BreakGlassDeclaration::fromSchema(schema: $entity) === null) {
			throw new NotAuthorizedException(
				message: 'Schema "' . ((string)($entity->getSlug() ?? $entity->getId())) . '" does not offer emergency access'
			);
		}

		return $entity;
	}//end offeredSchema()

	/**
	 * The record, looked up without the read check.
	 *
	 * @param string $register Register slug or id.
	 * @param string $id       Record uuid.
	 * @param Schema $schema   The schema the record belongs to.
	 *
	 * @return ObjectEntity The record.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function recordOf(string $register, string $id, Schema $schema): ObjectEntity {
		$registerEntity = $this->registers->find(id: $register, _rbac: false, _multitenancy: false);

		return $this->objects->find(identifier: $id, register: $registerEntity, schema: $schema, includeDeleted: false, _rbac: false);
	}//end recordOf()
}//end class
