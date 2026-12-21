<?php

/**
 * The record an emergency-access take is aimed at, looked up without the read check.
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


use LogicException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;

/**
 * The caller has no access yet, which is the point: a read check would answer 404 to the person this is for.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
class BreakGlassRecords {

	/**
	 * The schema the records belong to, set by forSchema().
	 *
	 * @var Schema|null
	 */
	private ?Schema $schema = null;

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Finds the register.
	 * @param MagicMapperInterface    $objects   Finds the record without the read check.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly MagicMapperInterface $objects,
	) {
	}//end __construct()

	/**
	 * These records, narrowed to one schema.
	 *
	 * @param Schema $schema The schema the records belong to.
	 *
	 * @return self A copy that looks records up in that schema.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function forSchema(Schema $schema): self {
		$copy         = clone $this;
		$copy->schema = $schema;

		return $copy;
	}//end forSchema()

	/**
	 * The record, looked up without the read check.
	 *
	 * @param string $register Register slug or id.
	 * @param string $id       Record uuid.
	 *
	 * @return ObjectEntity The record.
	 *
	 * @throws LogicException When no schema was set with forSchema().
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function find(string $register, string $id): ObjectEntity {
		$schema = ($this->schema ?? throw new LogicException('Narrow the records to a schema with forSchema() first.'));
		$entity = $this->registers->find(id: $register, _rbac: false, _multitenancy: false);

		return $this->objects->find(identifier: $id, register: $entity, schema: $schema, includeDeleted: false, _rbac: false);
	}//end find()
}//end class
