<?php

/**
 * ObjectActionsInterface: The actions recorded on one object, and what an object's trail lets a caller undo.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ActionScope;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The actions recorded on one object, and what an object's trail lets a caller undo.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ObjectActionsInterface
{

	/**
	 * Count the audit rows that belong to one object, excluding the evidence
	 * of its own destruction.
	 *
	 * Already-tombstoned rows are excluded: their payload is gone, so there is
	 * nothing left to destroy and counting them would make a preview promise
	 * work it will not do.
	 *
	 * @param string      $objectUuid The object's UUID.
	 * @param ActionScope $scope      The actions included (null for every action) and the actions never
	 *                                touched, such as the destruction record.
	 *
	 * @return int The number of rows that would be tombstoned.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function countObjectTrail(string $objectUuid, ActionScope $scope): int;

	/**
	 * One object's entries, optionally only some actions, newest first.
	 *
	 * Keyed on `object_uuid` rather than the numeric `object` id, because the
	 * caller this exists for reads a destruction record AFTER the object row
	 * is gone and the numeric id resolves to nothing.
	 *
	 * @param string                         $objectUuid The object's UUID.
	 * @param AuditTrail\ActionLookupOptions $options    The actions to return (every action when empty) and the row cap.
	 *
	 * @return array<int, AuditTrail> The matching rows, newest first.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function findObjectActions(string $objectUuid, AuditTrail\ActionLookupOptions $options): array;

	/**
	 * The entries a delete wrote for the objects it acted on, by the uuid of the object that triggered it.
	 *
	 * Reads the indexed `trigger_object` column, so the dependants of one
	 * delete are one indexed lookup rather than a scan of the `changed` JSON.
	 * Purged rows are left out: their evidence is gone.
	 *
	 * @param string                         $triggerObject The uuid of the object whose delete cascaded.
	 * @param AuditTrail\ActionLookupOptions $options       The actions to return (every action when empty) and the row cap.
	 *
	 * @return array<int, AuditTrail> The matching rows, oldest first.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function findTriggeredActions(string $triggerObject, AuditTrail\ActionLookupOptions $options): array;

	/**
	 * Tombstone the audit rows that belong to one object.
	 *
	 * ⚠️ Tombstones rather than deletes, for the same reason {@see clearLogs()}
	 * does: the table carries a SHA-256 chain and physically removing a row
	 * mid-chain is indistinguishable from tampering (or#2265). The payload and
	 * the personal identifiers go; the row, its `created` and its hash pair
	 * stay, so the destruction stays provable.
	 *
	 * Rows whose action is listed in `$excludeActions` are never touched. That
	 * is how the evidence of a destruction survives the destruction it
	 * describes.
	 *
	 * @param string      $objectUuid The object's UUID.
	 * @param ActionScope $scope      The actions included (null for every action) and the actions never
	 *                                touched, such as the destruction record.
	 *
	 * @return int The number of rows tombstoned.
	 *
	 * @throws \Exception When the statement fails.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function tombstoneObjectTrail(string $objectUuid, ActionScope $scope): int;

	/**
	 * Revert an object to a point in its trail.
	 *
	 * @param mixed                    $identifier The object itself, or its ID, UUID or URI to look it up by.
	 * @param AuditTrail\RevertOptions $options    The reversion point and the version handling.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found
	 * @throws \Exception If revert fails
	 *
	 * @return ObjectEntity The reverted object (unsaved)
	 */
	public function revertObjectWith(mixed $identifier, AuditTrail\RevertOptions $options): ObjectEntity;

}//end interface
