<?php

/**
 * CaseItemLookupInterface: one role of CaseItemMapperInterface.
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

/**
 * Find case-plan items by uuid, object or realisation, and count the open ones of an object.
 */
interface CaseItemLookupInterface {

	/**
	 * Find a plan item by its public uuid.
	 *
	 * @param string $uuid The item uuid.
	 *
	 * @return CaseItem The item.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such item exists.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function findByUuid(string $uuid): CaseItem;

	/**
	 * The whole plan of one object: every row, tree order.
	 *
	 * ONE indexed read by the anchor. No run uuid is involved, so a plan on
	 * an object that never had a run reads identically.
	 *
	 * @param string $objectUuid The anchoring object's uuid.
	 *
	 * @return array<int, CaseItem> The rows, parents before children by id.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-the-case-is-the-openregister-object
	 */
	public function findByObject(string $objectUuid): array;

	/**
	 * How many non-terminal rows an object has: the cheap "is there a live
	 * plan here at all" question an object-event listener asks first.
	 *
	 * @param string $objectUuid The anchoring object's uuid.
	 *
	 * @return int The open row count.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function countOpenByObject(string $objectUuid): int;

	/**
	 * The plan items realised by a task or a run: the reverse lookup.
	 *
	 * @param string $realisationUuid The task or run uuid.
	 *
	 * @return array<int, CaseItem> The rows (normally one).
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-human-plan-item-is-realised-by-a-task-and-a-stage-may-be-realised-by-a-flow-run
	 */
	public function findByRealisation(string $realisationUuid): array;
}//end interface
