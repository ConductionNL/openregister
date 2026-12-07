<?php
/**
 * AuditHistoryInterface: where Core reads, counts, tombstones and reverts the audit history.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrail\ActionScope;
use OCA\OpenRegister\Db\AuditTrail\ActorTrailQuery;
use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The audit history as Core reads it: one object's actions, one actor's trail, counts, the tombstone
 * of an erased object's trail, a revert to an earlier state and the statistics of the trail.
 *
 * Core owns the port; the audit trail (Compliance) does the work. Core's AuditTrailMapperInterface
 * extends this port, so the mapper bound to that interface is the one implementation.
 */
interface AuditHistoryInterface {

	/**
	 * One object's audit entries, newest first.
	 *
	 * @param string              $objectUuid The object's uuid.
	 * @param ActionLookupOptions $options    The actions to read, the most to read and the window.
	 *
	 * @return array<int, \OCA\OpenRegister\Kernel\Contracts\Core\AuditRecordInterface> The entries.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function findObjectActions(string $objectUuid, ActionLookupOptions $options): array;

	/**
	 * How many live audit entries one object has.
	 *
	 * @param string      $objectUuid The object's uuid.
	 * @param ActionScope $scope      The actions to count (null for all).
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function countObjectTrail(string $objectUuid, ActionScope $scope): int;

	/**
	 * Tombstone one object's audit entries: the payload goes, the chain stays verifiable.
	 *
	 * @param string      $objectUuid The object's uuid.
	 * @param ActionScope $scope      The actions to tombstone (null for all).
	 *
	 * @return int The number of entries tombstoned.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function tombstoneObjectTrail(string $objectUuid, ActionScope $scope): int;

	/**
	 * The audit entries one actor wrote, newest first.
	 *
	 * @param ActorTrailQuery $query The actor, the page and the window.
	 *
	 * @return array{results: array<int, \OCA\OpenRegister\Kernel\Contracts\Core\AuditRecordInterface>, total: int} The page and the total.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function findActorTrail(ActorTrailQuery $query): array;

	/**
	 * Revert an object to its state at an earlier point of its audit trail.
	 *
	 * @param mixed         $identifier The object's id, uuid or entity.
	 * @param RevertOptions $options    The reversion point and the version handling.
	 *
	 * @return ObjectEntity The reverted (unsaved) object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the object is not found.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function revertObjectWith(mixed $identifier, RevertOptions $options): ObjectEntity;

	/**
	 * The statistics of the audit trail, keyed: `totals`, `actionChart`, `actionDistribution` and
	 * `mostActiveObjects`, each as the mapper's method of that name returns it.
	 *
	 * @param AuditStatisticsScope $scope The register, schema, window and limit.
	 *
	 * @return array{totals: array, actionChart: array, actionDistribution: array, mostActiveObjects: array} The statistics.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function statistics(AuditStatisticsScope $scope): array;
}//end interface
