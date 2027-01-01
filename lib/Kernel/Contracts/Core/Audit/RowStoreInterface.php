<?php

/**
 * RowStoreInterface: Stores audit rows: one, many at once, updated, or deleted.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\Entity;

/**
 * Stores audit rows: one, many at once, updated, or deleted.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface RowStoreInterface
{

	/**
	 * Create audit trail rows for many object changes with batched inserts.
	 *
	 * Each entry is an array with keys `old` (?ObjectEntity), `new` (?ObjectEntity)
	 * and `action` (string). Rows are built through the exact same
	 * {@see buildEntry()} logic as {@see createAuditTrail()} so their content
	 * is identical, but they are persisted with one multi-row INSERT per chunk of
	 * 100 instead of one INSERT (plus 3 hash-chain queries) per row. After each
	 * chunk the rows are sealed into the SHA-256 hash chain in a single batched
	 * pass ({@see AuditHashService::sealRows()}). Sealing stays fail-soft exactly
	 * like the single-row path: a sealing hiccup logs and leaves rows unhashed
	 * rather than losing the audit records.
	 *
	 * @param array $entries Mixed list: ['old' => ?ObjectEntity, 'new' => ?ObjectEntity, 'action' => string,
	 *                       'cascadeContext' => ?array] entries built through {@see buildEntry()}, and/or
	 *                       pre-built AuditTrail entities (each must carry a uuid) persisted as-is
	 * @param int $chunkSize Number of rows per multi-row INSERT statement
	 *
	 * @return AuditTrail[] The persisted audit trail entities (ids populated)
	 *
	 * @throws \OCP\DB\Exception If a database error occurs during insert
	 *
	 * @psalm-return list<AuditTrail>
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function insertAuditTrails(array $entries, int $chunkSize = 100): array;

	/**
	 * Insert through the mapper (QBMapper).
	 *
	 * @param AuditTrail $entity The entity.
	 *
	 * @return AuditTrail The stored entity.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Delete through the mapper (QBMapper).
	 *
	 * @param AuditTrail $entity The entity.
	 *
	 * @return AuditTrail The stored entity.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param AuditTrail $entity The entity.
	 *
	 * @return AuditTrail The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;

	/**
	 * Updates an entity in the database
	 *
	 * @param AuditTrail $entity The entity to update
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the entity does not exist
	 *
	 * @return AuditTrail The updated entity
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function update(Entity $entity): AuditTrail;

	/**
	 * Stamp an audit row's expiry and retention source from the retention of
	 * the object it describes.
	 *
	 * The one place every audit writer takes its expiry from. Rows built here
	 * got it in or#2265; the referential-integrity rows and the file audit
	 * rows kept a flat `+30 days` until or#4101, so the record of why a
	 * reference was cleared, or which file of a record under legal hold was
	 * renamed, was purged a month later. A writer that builds its own row
	 * calls this before inserting it, so the expiry is part of the sealed
	 * canonical JSON.
	 *
	 * Without an object (it could not be found) the row is retained
	 * indefinitely: the failure being guarded against is evidence
	 * disappearing, not disk filling.
	 *
	 * @param AuditTrail $auditTrail The row to stamp.
	 * @param ObjectEntity|null $objectEntity The object the row describes, or null when it could not be found.
	 *
	 * @return AuditTrail The same row, stamped.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function applyRetentionExpiry(AuditTrail $auditTrail, ?ObjectEntity $objectEntity): AuditTrail;

}//end interface
