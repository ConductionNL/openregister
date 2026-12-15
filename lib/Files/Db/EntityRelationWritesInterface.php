<?php

/**
 * EntityRelationWritesInterface: stores and marks entity relation rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Files\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Stores entity relation rows and marks them anonymised.
 *
 * A role of {@see EntityRelationMapperInterface}, which extends it.
 */
interface EntityRelationWritesInterface {

	/**
	 * Probe whether a relation already exists at a specific position
	 * for a (file, entity) pair.
	 *
	 * Used by `ManualEntityService` to make manual-entity adds
	 * idempotent: re-calling the endpoint for the same value on the
	 * same file does NOT create duplicate relation rows. The dedup key
	 * is the full (fileId, entityId, chunkId, positionStart, positionEnd)
	 * tuple — same positions across different entities (e.g. position
	 * 142 has both `"Jan Jansen"` PERSON and `"Jansen"` PERSON entities)
	 * are legitimately distinct rows.
	 *
	 * @param int           $fileId  Nextcloud file id.
	 * @param EntityMention $mention The entity, chunk and span within the chunk.
	 *
	 * @return bool True when a row with exactly these five values exists.
	 */
	public function existsForFileAtPosition(int $fileId, EntityMention $mention): bool;

	/**
	 * Insert multiple relation rows in a single pass.
	 *
	 * The caller is expected to manage the surrounding transaction
	 * (`IDBConnection::beginTransaction()` / `commit()` / `rollBack()`).
	 * `ManualEntityService` does this so the entity-create + batch
	 * relation insert + audit-trail write all commit atomically.
	 *
	 * Each input row is an associative array carrying the fields the
	 * caller wants to persist. Recognised keys (all optional unless
	 * marked):
	 *
	 *   - `entityId`          (required, int)
	 *   - `fileId`            (int|null)
	 *   - `chunkId`           (int|null)
	 *   - `objectId`          (int|null)
	 *   - `emailId`           (int|null)
	 *   - `positionStart`     (int)
	 *   - `positionEnd`       (int)
	 *   - `confidence`        (float)
	 *   - `detectionMethod`   (string)
	 *   - `context`           (string|null)
	 *   - `role`              (string|null)
	 *   - `anonymized`        (bool)
	 *   - `skipAnonymization` (bool)
	 *   - `bases`             (array|null)
	 *   - `createdAt`         (DateTime, defaults to now)
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to insert.
	 *
	 * @return \OCA\OpenRegister\Db\EntityRelation[] The inserted entities with their generated ids,
	 *                          in the same order as the input.
	 *
	 * @throws \Throwable Any DB error is re-thrown verbatim so the caller's
	 *                    transaction can roll back.
	 */
	public function insertBatch(array $rows): array;

	/**
	 * Mark entity relations as anonymized, persisting each entity's EXACT
	 * emitted placeholder into its `anonymized_value`.
	 *
	 * The scope-local placeholder (number + localized label) is computed once,
	 * at anonymise time, inside the run — it is not otherwise recoverable later
	 * (the number depends on the scope and is not derivable from the stored
	 * rows alone). Persisting it here, per relation, is the only durable record
	 * of "what each entity became" — and it lives exactly as long as the
	 * relation does (overwritten on re-anonymise, removed when the relation is
	 * deleted/re-extracted), so there is no separate store to keep in sync or
	 * clean up.
	 *
	 * ONLY the entities actually redacted are marked: each `entity_id` present
	 * in `$placeholders` (i.e. the entities that were substituted into
	 * the document) has all its non-skipped relations on the file set to
	 * `anonymized = true` with `anonymized_value` = its exact placeholder.
	 *
	 * This intentionally does NOT blanket-mark every non-skipped relation:
	 * an entity that was detected but NOT redacted (absent from the map — e.g.
	 * a value matched only under a second type, or filtered out) was never
	 * substituted into the document, so marking it anonymized would make the
	 * grondslagen-summary list a placeholder that isn't in the file and (with
	 * no scope-local number) leak the global entity id. Skip decisions are
	 * honoured (skipped rows untouched).
	 *
	 * @param int $fileId The file ID.
	 * @param array<int|string, string> $placeholders Keys are int|string,
	 *        not string: a stringified entity id is a canonical numeric string,
	 *        which PHP coerces to an int array key. Map of entity id → the
	 *                                                exact placeholder emitted for it
	 *                                                (e.g. "7" => "[PERSOON: 1]").
	 *
	 * @return int Number of relation rows marked anonymized.
	 */
	public function markAsAnonymizedWithPlaceholders(int $fileId, array $placeholders): int;

	/**
	 * Insert through the mapper (QBMapper).
	 *
	 * @param \OCA\OpenRegister\Db\EntityRelation $entity The entity.
	 *
	 * @return \OCA\OpenRegister\Db\EntityRelation The stored entity.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update through the mapper (QBMapper).
	 *
	 * @param \OCA\OpenRegister\Db\EntityRelation $entity The entity.
	 *
	 * @return \OCA\OpenRegister\Db\EntityRelation The stored entity.
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete through the mapper (QBMapper).
	 *
	 * @param \OCA\OpenRegister\Db\EntityRelation $entity The entity.
	 *
	 * @return \OCA\OpenRegister\Db\EntityRelation The stored entity.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param \OCA\OpenRegister\Db\EntityRelation $entity The entity.
	 *
	 * @return \OCA\OpenRegister\Db\EntityRelation The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;
}//end interface
