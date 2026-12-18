<?php

/**
 * MagicObjectEntityWriterInterface: Inserts, updates and restores one object entity, and records its folder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Inserts, updates and restores one object entity, and records its folder.
 *
 * One role of MagicObjectWriterInterface: a caller that needs only this role types against it.
 */
interface MagicObjectEntityWriterInterface {
	/**
	 * Insert ObjectEntity into register+schema table.
	 *
	 * @param ObjectEntity $entity The object entity to insert.
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param bool $dispatchEvents Whether to dispatch events.
	 * @param bool $failIfExists Insert-only: refuse instead of updating when the identifier is taken.
	 *
	 * @throws Exception If insertion fails.
	 *
	 * @return ObjectEntity The inserted object entity.
	 */
	public function insertObjectEntity(
		ObjectEntity $entity, Register $register, Schema $schema, bool $dispatchEvents, bool $failIfExists
	): ObjectEntity;

	/**
	 * Update ObjectEntity in register+schema table.
	 *
	 * @param ObjectEntity $entity The object entity to update.
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param ObjectEntity|null $oldEntity The old entity for comparison.
	 *
	 * @throws Exception If update fails.
	 *
	 * @return ObjectEntity The updated object entity.
	 */
	public function updateObjectEntity(ObjectEntity $entity, Register $register, Schema $schema, ?ObjectEntity $oldEntity = null): ObjectEntity;

	/**
	 * Restore a soft-deleted object by clearing its `_deleted` marker.
	 *
	 * Objects live in per-register/schema magic tables (oc_openregister_table_*),
	 * NOT in the legacy generic `openregister_objects` table. A direct
	 * `UPDATE openregister_objects` therefore matches zero rows — which is why
	 * the previous restore reported success but never un-deleted anything. This
	 * resolves the object's owning magic table (including deleted rows) and
	 * sets `_deleted = NULL` on the correct table.
	 *
	 * @param string $uuid The UUID (or id/slug) of the deleted object.
	 *
	 * @return ObjectEntity The restored object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the object is not found.
	 * @throws Exception If register/schema context cannot be resolved.
	 */
	public function restoreObject(string $uuid): ObjectEntity;

	/**
	 * Record the node id of an object's files folder as bookkeeping, not as an edit of the object.
	 *
	 * The files folder is made on demand, often by a request that only lists
	 * the object's files (a portal showing a case's documents). Storing its id
	 * through update() ran the whole save path for that read: the updating and
	 * updated events, so every save-time listener (calculations, quality
	 * scoring, retention, other apps' handlers) ran as whoever was reading,
	 * with no audit row and no version bump to show for it. This write touches
	 * the `_folder` column of the one row and nothing else, dispatches no
	 * lifecycle event, and only lands while the stored value is still empty or
	 * what the caller read, so it never repoints a folder another request
	 * recorded first. It mirrors RegisterFolderRecorder for registers.
	 *
	 * @param ObjectEntity $entity The object whose folder was made.
	 * @param string|null $expected The folder value read before the folder was made: null or '' for none,
	 *                              or the legacy path that no longer resolves.
	 * @param string $folderId The node id of the folder the file service made or found.
	 *
	 * @return bool True when this call recorded the id; false when another request recorded one first.
	 *
	 * @throws Exception If the object has no uuid or its register and schema cannot be resolved.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-recording-an-objects-folder-id-is-bookkeeping-req-ofib-001
	 */
	public function recordFolder(ObjectEntity $entity, ?string $expected, string $folderId): bool;
}//end interface
