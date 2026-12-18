<?php

/**
 * CaseItemWritesInterface: one role of CaseItemMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\CaseItem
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

namespace OCA\OpenRegister\Db\CaseItem;

use OCA\OpenRegister\Db\CaseItem;
use OCP\AppFramework\Db\Entity;

/**
 * Insert, conditionally update and delete case-plan items.
 */
interface CaseItemWritesInterface {

	/**
	 * Insert, stamping `uuid` and `created` when absent.
	 *
	 * @param Entity $entity The plan item to insert.
	 *
	 * @return CaseItem The inserted item, with its id.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function insert(Entity $entity): CaseItem;

	/**
	 * Persist a transition ONLY if the row is still in the state it was read in.
	 *
	 * Mirrors QBMapper::update() field by field (updated fields only) with the
	 * extra predicate. Two callers can both pass the in-memory legality check;
	 * exactly one of them changes the row, and the other learns it here.
	 *
	 * @param CaseItem $item The item, with its setters already applied.
	 * @param string $expectedState The state the caller read before mutating.
	 *
	 * @return boolean True when the row moved; false when somebody else moved it first.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function updateIfState(CaseItem $item, string $expectedState): bool;

	/**
	 * Delete one plan item row.
	 *
	 * @param Entity $entity The item to delete.
	 *
	 * @return Entity The deleted item.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Remove every row of one object.
	 *
	 * Called when the object is deleted, so a re-created uuid never inherits
	 * the rows of the object it replaces.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many rows were removed.
	 *
	 * @spec exclude shared mapper plumbing, not a capability of its own
	 */
	public function deleteByObject(string $objectUuid): int;
}//end interface
