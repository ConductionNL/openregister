<?php

/**
 * EntityRelationRedactionReadsInterface: the reads the anonymisation and review steps make.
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


/**
 * The per-file reads anonymisation, its report and the detection review make.
 *
 * Implemented by {@see \OCA\OpenRegister\Db\EntityRelationRedactionReads}, apart from the
 * mapper, so the mapper keeps the writes and the lookups.
 */
interface EntityRelationRedactionReadsInterface {

	/**
	 * Find anonymised entity relations with the full decision-metadata + entity context for a file.
	 *
	 * Differs from {@see findEntitiesForFile} in two ways:
	 *
	 *   1. Filters to rows where `r.anonymized = true` — the caller wants
	 *      the "what was actually redacted" set, not the "what was detected" set.
	 *   2. Selects `r.bases`, `r.skip_anonymization`, `r.anonymized`,
	 *      `r.anonymized_value` so downstream renderers (DocuDesk's
	 *      `anonymisation-grondslagen-summary` change) can produce a
	 *      grondslagen-traceable audit page without an N+1 of `find($id)`
	 *      calls.
	 *
	 * Returned rows are flat associative arrays. `bases` is JSON-decoded
	 * into an `array` (or null if the column is null in the DB).
	 *
	 * @param int $fileId The Nextcloud file ID.
	 *
	 * @return array<int, array<string, mixed>> Rows shaped as
	 *                                          `{relation_id, entity_id, position_start, position_end, confidence,
	 *                                          entity_type, entity_value, category, bases (array|null),
	 *                                          skip_anonymization (bool), anonymized (bool), anonymized_value (string|null)}`.
	 */
	public function findAnonymisedEntitiesWithBasesForFile(int $fileId): array;

	/**
	 * Build a `(entity_value → {id, type})` map for every entity relation on a file.
	 *
	 * Used by `DocumentProcessingHandler::anonymizeDocument` to look up the
	 * stable `entity_id` for each entity occurrence so the in-file
	 * placeholder format `[<TYPE>: <entity_id>]` matches what downstream
	 * consumers (DocuDesk's grondslagen-summary report) display. Without
	 * this lookup the anonymise step generates a fresh UUID-prefix per
	 * call, and the report's view of "what's in the file" diverges from
	 * the actual substitution.
	 *
	 * Returns a single entry per distinct `entity_value` on the file.
	 * When the same value is detected as multiple `entity_types`, the
	 * first one encountered wins — callers should use their own
	 * `entityType` to discriminate at the substitution site.
	 *
	 * @param int $fileId The Nextcloud file ID whose entity relations are mapped.
	 *
	 * @return array<string, array{id: int, type: string}> Map keyed by entity value.
	 */
	public function findEntityIdsByValueForFile(int $fileId): array;

	/**
	 * Load the entity-relation rows for several files in one query — the
	 * multi-file sibling of `findEntityIdsByValueForFile`.
	 *
	 * Used by the per-dossier placeholder numbering (Decision 3): the dossier
	 * number is recomputed as a pure function of the dossier's stored rows, so
	 * this returns the raw `(entity_id, file_id, position_start)` tuples for
	 * every relation on the given files. The caller (`PlaceholderIdTranslator`)
	 * imposes the total stable order `(file_id, position_start, entity_id)` and
	 * ranks distinct `entity_id`s by first appearance. No join to
	 * `openregister_entities` is needed — the relation row already carries the
	 * `entity_id` that is the numbering key.
	 *
	 * @param array<int, int> $fileIds The Nextcloud file IDs of the dossier's files.
	 *
	 * @return array<int, array{entity_id: int, file_id: int, position_start: int}>
	 *                                                                              One record per relation row across all given files (unordered;
	 *                                                                              the caller imposes the ranking order).
	 */
	public function findEntityIdsByValueForFiles(array $fileIds): array;

	/**
	 * Find entity relations for the anonymise pass — skip-aware.
	 *
	 * Same shape as `findEntitiesForFile` but filters out rows the operator
	 * has flagged with `skip_anonymization = true`. The anonymise flow
	 * (`FileTextController::anonymizeFile`) uses this method to build the
	 * replacements list so skipped occurrences are excluded from redaction.
	 * Each row also carries the relation's `bases` (the exception grounds).
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return array<int, array<string, mixed>> Array of entity rows joined with their \OCA\OpenRegister\Db\EntityRelation record.
	 */
	public function findEntitiesForAnonymization(int $fileId): array;

	/**
	 * Collect distinct `Entity.value` strings for relations on a file flagged
	 * with `skip_anonymization = true`.
	 *
	 * Used by the anonymise text-replacement code path as a defensive filter:
	 * even when the caller (e.g. DocuDesk) passes an entities[] payload that
	 * includes skipped occurrences, the redaction step removes those entries
	 * by matching their `text` against the values returned here. Per the
	 * `entity-relation-grondslagen` spec: "skipped relations are never
	 * redacted, full stop", regardless of caller behaviour.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return array<int, string> Distinct entity values for skipped relations.
	 */
	public function findSkippedEntityValuesForFile(int $fileId): array;

	/**
	 * The detections of a file's current run, with each one's redaction decision.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return list<array<string, mixed>> Rows with `relation_id`, `entity_type`, `entity_value`,
	 *                                    `position_start` and `redaction_decision`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	public function findDetectionsForReview(int $fileId): array;
}//end interface
