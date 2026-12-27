<?php

/**
 * OpenRegister Object Removal
 *
 * Removes one resolved object: the permanent delete (row and folder) and the soft delete (marked, audited), and the cache invalidation after them.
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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;

/**
 * Writes the removal of a single object for DeleteObject.
 *
 * Built by DeleteObject from its own store, recording and delegate bundles.
 */
final class ObjectRemoval {

	/**
	 * ObjectRemoval constructor
	 *
	 * @param DeletionStore     $store      The object rows, their cache and their folders.
	 * @param DeletionRecording $recording  The audit trail, its settings and the deleting user and organisation.
	 * @param DeletionDelegates $delegates  The object-event dispatcher.
	 */
	public function __construct(
		private readonly DeletionStore $store,
		private readonly DeletionRecording $recording,
		private readonly DeletionDelegates $delegates,
	) {
	}//end __construct()

	/**
	 * Physically remove an object, its bound folder and its cached queries (archival destruction).
	 *
	 * BUG-OBJ-2: the bound Nextcloud folder is destroyed BEFORE the record is removed, so the
	 * object still resolves its folder binding. A removed draft leaves one audit-trail entry
	 * without its content (decision 226); every other permanent delete is recorded by the
	 * workflow that asked for it.
	 *
	 * @param DeletionTarget $target The object to remove.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function deletePermanently(DeletionTarget $target): void {
		$objectEntity = $target->object;
		$this->recording->audit->logger->info(
			message: '[DeleteObject] Permanent deletion requested (archival destruction)',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $objectEntity->getUuid()]
		);

		$this->removeFolderAndRecord(target: $target);

		$this->announcePermanentDeletion(target: $target);

		$this->store->cacheHandler->invalidateForObjectChange(
			registerId: $target->registerCacheId(),
			schemaId: $target->schemaCacheId(),
			operation: 'permanent_delete'
		);
	}//end deletePermanently()

	/**
	 * Destroy the bound folder, then the record (BUG-OBJ-2: in that order).
	 *
	 * @param DeletionTarget $target The object to remove.
	 *
	 * @return void
	 */
	private function removeFolderAndRecord(DeletionTarget $target): void {
		$this->deleteObjectFolder(objectEntity: $target->object);

		$this->store->objectEntityMapper->deleteObjectIn(
			table: new RegisterSchema(register: $target->register, schema: $target->schema),
			// The guards were asked in delete(), before the folder was removed.
			delete: new MagicObjectDelete(entity: $target->object, hardDelete: true, dispatchEvents: false)
		);
	}//end removeFolderAndRecord()

	/**
	 * Announce a permanent delete and, for a draft, leave its one audit-trail entry (decision 226).
	 *
	 * The mapper's deleteObjectIn() never dispatches ObjectDeletedEvent, so listeners such as an
	 * external search-index sync only learn of a permanent delete from here.
	 *
	 * @param DeletionTarget $target The removed object.
	 *
	 * @return void
	 */
	private function announcePermanentDeletion(DeletionTarget $target): void {
		$objectEntity = $target->object;
		if ($this->delegates->eventDispatcher !== null) {
			(new ObjectEventGate(events: $this->delegates->eventDispatcher))->deleted(object: $objectEntity);
		}

		if ($objectEntity->isDraft() === true) {
			(new DraftRemovalRecord(auditTrail: $this->recording->audit->trail, logger: $this->recording->audit->logger))->write(
				removed: new RemovedDraft(draft: $objectEntity, register: $target->register, schema: $target->schema)
			);
		}
	}//end announcePermanentDeletion()





	/**
	 * Delete the Nextcloud folder bound to an object (BUG-OBJ-2).
	 *
	 * Resolves the object's bound folder via FileService and removes it, destroying
	 * any attached file contents. No-op when FileService is unavailable (e.g. unit
	 * tests), the object has no bound folder, or the folder can no longer be resolved.
	 * Failures are logged and swallowed so a missing/legacy folder never blocks the
	 * deletion of the database record.
	 *
	 * @param ObjectEntity $objectEntity The object whose folder must be removed
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function deleteObjectFolder(ObjectEntity $objectEntity): void {
		// Skip objects that never had a folder bound (nothing to clean up).
		if ($this->store->fileService === null || $this->hasBoundFolder(objectEntity: $objectEntity) === false) {
			return;
		}

		try {
			$this->removeObjectFolder(fileService: $this->store->fileService, objectEntity: $objectEntity);
		} catch (\Throwable $e) {
			// A missing or legacy folder must not abort the permanent delete.
			$this->logFolderRemovalFailure(objectEntity: $objectEntity, error: $e);
		}
	}//end deleteObjectFolder()

	/**
	 * Whether the object has a folder bound to it.
	 *
	 * @param ObjectEntity $objectEntity The object.
	 *
	 * @return bool
	 */
	private function hasBoundFolder(ObjectEntity $objectEntity): bool {
		$folderBinding = $objectEntity->getFolder();
		return ($folderBinding !== null && $folderBinding !== '');
	}//end hasBoundFolder()

	/**
	 * Delete the object's Nextcloud folder, when it resolves, and log the removal.
	 *
	 * @param ObjectFolderLookupInterface $fileService  The file service.
	 * @param ObjectEntity               $objectEntity The object.
	 *
	 * @return void
	 */
	private function removeObjectFolder(ObjectFolderLookupInterface $fileService, ObjectEntity $objectEntity): void {
		$folder = $fileService->getObjectFolder(objectEntity: $objectEntity);
		if ($folder === null) {
			return;
		}

		$folder->delete();

		$this->recording->audit->logger->info(
			message: '[DeleteObject] Removed Nextcloud folder for permanently deleted object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $objectEntity->getUuid(),
			]
		);
	}//end removeObjectFolder()

	/**
	 * Log a folder that could not be removed during a permanent delete.
	 *
	 * @param ObjectEntity $objectEntity The object.
	 * @param \Throwable   $error        Why it could not be removed.
	 *
	 * @return void
	 */
	private function logFolderRemovalFailure(ObjectEntity $objectEntity, \Throwable $error): void {
		$this->recording->audit->logger->warning(
			message: '[DeleteObject] Failed to remove Nextcloud folder during permanent delete',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $objectEntity->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logFolderRemovalFailure()




}//end class
