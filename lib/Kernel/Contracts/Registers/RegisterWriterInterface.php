<?php

/**
 * RegisterWriterInterface: one role of RegisterMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Registers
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

namespace OCA\OpenRegister\Kernel\Contracts\Registers;

use OCA\OpenRegister\Db\Register;
use OCP\AppFramework\Db\Entity;

/**
 * Create, update and delete registers.
 *
 * A role of {@see \OCA\OpenRegister\Db\RegisterMapperInterface}, which extends it.
 */
interface RegisterWriterInterface {

	/**
	 * Insert a new entity
	 *
	 * Includes RBAC permission check and auto-sets organisation from active session.
	 *
	 * @param Register $entity The entity to insert
	 *
	 * @return Register The inserted entity
	 *
	 * @throws \Exception If RBAC permission check fails
	 * @psalm-suppress LessSpecificImplementedReturnType - Register is more specific than Entity
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Create a new register from an array of data
	 *
	 * @param array $object The data to create the register from
	 *
	 * @return Register The created register
	 */
	public function createFromArray(array $object): Register;

	/**
	 * Update an entity
	 *
	 * @param Register $entity The entity to update
	 *
	 * @return Register The updated entity
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Register is more specific than Entity
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-a-register-save-that-changes-nothing-publishes-nothing
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Update an existing register from an array of data
	 *
	 * @param int $id The ID of the register to update
	 * @param array $object The new data for the register
	 *
	 * @return Register The updated register
	 */
	public function updateFromArray(int $id, array $object): Register;

	/**
	 * Delete a register only if no objects are attached
	 *
	 * @param Register $entity The register to delete
	 *
	 * @throws \Exception If objects are still attached to the register
	 *
	 * @return Register The deleted register
	 */
	public function delete(Entity $entity): Register;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param Register $entity The entity.
	 *
	 * @return Register The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;
}//end interface
