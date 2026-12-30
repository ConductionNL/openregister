<?php

/**
 * OpenRegister Object Soft Removal
 *
 * The soft delete of one resolved object: marked deleted, audited, caches dropped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\WritePhaseProbe;

/**
 * Marks an object deleted instead of removing its row, for DeleteObject.
 */
final class ObjectSoftRemoval {

	/**
	 * Invalidates the caches of a soft-deleted object.
	 *
	 * @var DeletedObjectCaches
	 */
	private readonly DeletedObjectCaches $caches;

	/**
	 * ObjectSoftRemoval constructor
	 *
	 * @param DeletionStore     $store     The object rows and their cache.
	 * @param DeletionRecording $recording The audit trail, its settings and the deleting user and organisation.
	 * @param DeletionDelegates $delegates The object-event dispatcher.
	 */
	public function __construct(
		private readonly DeletionStore $store,
		private readonly DeletionRecording $recording,
		private readonly DeletionDelegates $delegates,
	) {
		$this->caches = new DeletedObjectCaches($store, $recording);
	}//end __construct()

	/**
	 * Mark an object deleted for the session user, then invalidate caches, audit the delete
	 * and announce it as a soft ObjectDeletedEvent.
	 *
	 * Soft delete intentionally LEAVES the bound Nextcloud folder in place so the object and its
	 * attachments can be restored (BUG-OBJ-2).
	 *
	 * @param DeletionTarget            $target         The object to mark deleted.
	 * @param array<string, mixed>|null $cascadeContext Referential-integrity cascade metadata, if any.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/incremental-sync/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	public function softDelete(DeletionTarget $target, ?array $cascadeContext): void {
		$this->markDeleted(target: $target);
		(new WritePhaseProbe())->stamp('del.update');
		$this->invalidateAfterSoftDelete(target: $target);
		(new WritePhaseProbe())->stamp('del.cache');
		$this->auditAndAnnounce(objectEntity: $target->object, cascadeContext: $cascadeContext);
	}//end softDelete()

	/**
	 * Audit a soft delete when audit trails are on, then announce it as a soft ObjectDeletedEvent.
	 *
	 * @param ObjectEntity              $objectEntity   The object marked deleted.
	 * @param array<string, mixed>|null $cascadeContext Referential-integrity cascade metadata, if any.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function auditAndAnnounce(ObjectEntity $objectEntity, ?array $cascadeContext): void {
		if ($this->isAuditTrailsEnabled() === true) {
			$this->auditSoftDelete(objectEntity: $objectEntity, cascadeContext: $cascadeContext);
		}

		(new WritePhaseProbe())->stamp('del.audit');

		// The update announced a change; the delete is announced too, marked soft (#4299).
		if ($this->delegates->eventDispatcher !== null) {
			(new ObjectEventGate(events: $this->delegates->eventDispatcher))->softDeleted(object: $objectEntity);
		}
	}//end auditAndAnnounce()

	/**
	 * Stamp the session user's deletion metadata on the object and persist it.
	 *
	 * @param DeletionTarget $target The object to mark deleted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	private function markDeleted(DeletionTarget $target): void {
		$preDeleteState = $this->stampDeletion(target: $target);

		// @psalm-suppress InvalidArgument - ObjectEntity extends Entity.
		$this->store->objectEntityMapper->update(entity: $target->object, register: $target->register, schema: $target->schema, oldEntity: $preDeleteState);
	}//end markDeleted()

	/**
	 * Set the deletion metadata on the object and return its state from before.
	 *
	 * @param DeletionTarget $target The object to mark deleted.
	 *
	 * @return ObjectEntity The pre-delete snapshot, the update's old entity.
	 */
	private function stampDeletion(DeletionTarget $target): ObjectEntity {
		$objectEntity = $target->object;
		$deletionData = $this->recording->attribution->deletedMetadata(target: $target);
		// PERF: the snapshot skips the mapper's internal pre-update re-find.
		$preDeleteState = clone $objectEntity;
		$objectEntity->setDeleted($deletionData);
		// A deletion is a change: `updated` moves to the deletion moment.
		$objectEntity->setUpdated(new DateTime((string)$deletionData['deletedAt']));

		return $preDeleteState;
	}//end stampDeletion()

	/**
	 * Invalidate the caches a soft delete touches; a failure leaves the deletion standing.
	 *
	 * @param DeletionTarget $target The object marked deleted.
	 *
	 * @return void
	 */
	private function invalidateAfterSoftDelete(DeletionTarget $target): void {
		try {
			$this->store->cacheHandler->invalidateForObjectChange(
				object: $target->object,
				operation: 'soft_delete',
				registerId: $target->registerCacheId(),
				schemaId: $target->schemaCacheId()
			);
		} catch (\Exception $e) {
			// Soft deletion succeeds even if cache invalidation fails.
		}
	}//end invalidateAfterSoftDelete()

	/**
	 * Record a soft delete in the audit trail, with its cascade context and kept folder.
	 *
	 * @param ObjectEntity              $objectEntity   The object marked deleted.
	 * @param array<string, mixed>|null $cascadeContext Referential-integrity cascade metadata, if any.
	 *
	 * @return void
	 */
	private function auditSoftDelete(ObjectEntity $objectEntity, ?array $cascadeContext): void {
		// The cascade context is folded into the audit trail's initial INSERT by the mapper.
		$log = $this->recording->audit->trail->recordChange(
			change: new AuditedChange(
				old: $objectEntity,
				new: null,
				action: $this->auditAction(cascadeContext: $cascadeContext),
				details: new AuditedChangeDetails(cascadeContext: $cascadeContext, marks: $this->keptFolderMarks(objectEntity: $objectEntity))
			)
		);

		// The caller can reference the audit row from the entity it passed in.
		$objectEntity->setLastLog($log->jsonSerialize());
	}//end auditSoftDelete()

	/**
	 * The audit action of a soft delete: a plain delete, or the cascade's own action type.
	 *
	 * @param array<string, mixed>|null $cascadeContext Referential-integrity cascade metadata, if any.
	 *
	 * @return string The audit action.
	 */
	private function auditAction(?array $cascadeContext): string {
		if ($cascadeContext === null) {
			return 'delete';
		}

		return ($cascadeContext['action_type'] ?? 'referential_integrity.cascade_delete');
	}//end auditAction()

	/**
	 * The audit marks naming the folder a soft delete keeps, so a restore brings the files back (#4299).
	 *
	 * @param ObjectEntity $objectEntity The object marked deleted.
	 *
	 * @return array<string, string> The marks, empty when the object has no folder.
	 */
	private function keptFolderMarks(ObjectEntity $objectEntity): array {
		if (in_array($objectEntity->getFolder(), [null, ''], true) === true) {
			return [];
		}

		return ['keptFolder' => (string)$objectEntity->getFolder()];
	}//end keptFolderMarks()

	/**
	 * Invalidate caches per soft-deleted object (parity with delete()).
	 *
	 * @param ObjectEntity[] $deleted The successfully soft-deleted entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function invalidateCachesForDeleted(array $deleted): void {
		foreach ($deleted as $entity) {
			$this->caches->invalidate(entity: $entity);
		}
	}//end invalidateCachesForDeleted()

	/**
	 * Check if audit trails are enabled in the settings
	 *
	 * @return bool True if audit trails are enabled, false otherwise
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function isAuditTrailsEnabled(): bool {
		try {
			$retentionSettings = $this->recording->settingsService->getRetentionSettingsOnly();
			return $retentionSettings['auditTrailsEnabled'] ?? true;
		} catch (\Exception $e) {
			// If we can't get settings, default to enabled for safety.
			$this->recording->audit->logger->warning(
				message: '[DeleteObject] Failed to check audit trails setting, defaulting to enabled',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return true;
		}
	}//end isAuditTrailsEnabled()
}//end class
