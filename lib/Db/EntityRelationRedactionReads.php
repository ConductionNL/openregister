<?php

/**
 * The per-file entity relation reads of anonymisation, its report and the detection review.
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
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads the openregister_entity_relations rows of one file (or a few) the way
 * the anonymisation step, its report and the detection review need them. These
 * reads left EntityRelationMapper, which kept the writes and the lookups.
 */
final class EntityRelationRedactionReads implements EntityRelationRedactionReadsInterface {

	/**
	 * The relation table.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_entity_relations';

	/**
	 * Nextcloud's QueryBuilder ceiling for one IN() list.
	 *
	 * @var int
	 */
	private const MAX_IN_LIST_SIZE = 1000;

	/**
	 * Shapes the raw rows into the records the callers read.
	 *
	 * @var EntityRelationRows
	 */
	private readonly EntityRelationRows $rows;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(private readonly IDBConnection $db) {
		$this->rows = new EntityRelationRows();
	}//end __construct()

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
	#[\Override]
	public function findDetectionsForReview(int $fileId): array {
		$qb = self::fileEntitiesQuery(db: $this->db, fileId: $fileId);
		$qb->addSelect('r.redaction_decision')->orderBy('r.position_start', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return array_values($rows);
	}//end findDetectionsForReview()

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
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function findAnonymisedEntitiesWithBasesForFile(int $fileId): array {
		return array_map(
			fn (array $row): array => $this->rows->normaliseAnonymised(row: $row),
			$this->fetchAllRows(qb: $this->anonymisedEntitiesQuery(fileId: $fileId))
		);
	}//end findAnonymisedEntitiesWithBasesForFile()

	/**
	 * The query for a file's anonymised relation rows with their entities, in position order.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return IQueryBuilder
	 */
	private function anonymisedEntitiesQuery(int $fileId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...self::selectColumns(key: 'anonymisedEntity'))
			->from(self::TABLE, 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)),
					$qb->expr()->eq('r.anonymized', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
				)
			)
			->orderBy('r.position_start', 'ASC');

		return $qb;
	}//end anonymisedEntitiesQuery()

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
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function findEntityIdsByValueForFile(int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct(['e.id', 'e.type', 'e.value'])
			->from(self::TABLE, 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where($qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		return $this->rows->entityIdsByValue(rows: $this->fetchAllRows(qb: $qb));
	}//end findEntityIdsByValueForFile()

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
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function findEntityIdsByValueForFiles(array $fileIds): array {
		if ($fileIds === []) {
			return [];
		}

		$ids = array_values(array_unique(array_map('intval', $fileIds)));

		// Chunk below the 1000-expression IN() ceiling (Oracle limit enforced by
		// Nextcloud's QueryBuilder): a dossier can legitimately hold more than
		// 1000 files.
		$rows = [];
		foreach (array_chunk($ids, self::MAX_IN_LIST_SIZE) as $chunk) {
			$rows = array_merge($rows, $this->relationPositionRows(fileIds: $chunk));
		}

		return array_map($this->rows->positionRecord(...), $rows);
	}//end findEntityIdsByValueForFiles()

	/**
	 * The `(entity_id, file_id, position_start)` rows of the relations on at most
	 * MAX_IN_LIST_SIZE files.
	 *
	 * @param array<int, int> $fileIds The file ids, one IN() list.
	 *
	 * @return array<int, array<string, mixed>> The raw rows.
	 */
	private function relationPositionRows(array $fileIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('entity_id', 'file_id', 'position_start')
			->from(self::TABLE)
			->where(
				$qb->expr()->in(
					'file_id',
					$qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)
				)
			);

		return $this->fetchAllRows(qb: $qb);
	}//end relationPositionRows()

	/**
	 * Find entity relations for the anonymise pass — skip-aware.
	 *
	 * Same shape as `findEntitiesForFile` but filters out rows the operator
	 * has flagged with `skip_anonymization = true`. The anonymise flow
	 * (`FileTextController::anonymizeFile`) uses this method to build the
	 * replacements list so skipped occurrences are excluded from redaction.
	 *
	 * @param int $fileId The file ID.
	 *
	 * Each row also carries the relation's `bases`, the exception grounds the
	 * placeholder prints (REQ-PIS-011).
	 *
	 * @return array<int, array<string, mixed>> Array of entity rows joined with their Entity record.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-the-placeholder-carries-the-exception-ground-where-it-applies-req-pis-011
	 */
	#[\Override]
	public function findEntitiesForAnonymization(int $fileId): array {
		$qb = self::fileEntitiesQuery(db: $this->db, fileId: $fileId);
		$qb->addSelect('r.bases', 'r.policy_match');
		$qb->andWhere($qb->expr()->eq('r.skip_anonymization', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('r.position_start', 'ASC');

		$result = $qb->executeQuery();
		$entities = $result->fetchAll();
		$result->closeCursor();

		return $entities;
	}//end findEntitiesForAnonymization()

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
	#[\Override]
	public function findSkippedEntityValuesForFile(int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('e.value')
			->from(self::TABLE, 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where($qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('r.skip_anonymization', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));

		return array_values(
			array_filter(
				array_map(static fn (array $row): string => (string)($row['value'] ?? ''), $this->fetchAllRows(qb: $qb)),
				static fn (string $value): bool => $value !== ''
			)
		);
	}//end findSkippedEntityValuesForFile()

	/**
	 * Run a select and return all its rows, closing the cursor.
	 *
	 * @param IQueryBuilder $qb The select to run.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function fetchAllRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end fetchAllRows()

	/**
	 * The select of a file's relations joined with their entities, shared with
	 * the mapper's findEntitiesForFile().
	 *
	 * @param IDBConnection $db     The database connection.
	 * @param int           $fileId The file ID.
	 *
	 * @return IQueryBuilder The query.
	 */
	public static function fileEntitiesQuery(IDBConnection $db, int $fileId): IQueryBuilder {
		$qb = $db->getQueryBuilder();
		$qb->select(...self::selectColumns(key: 'fileEntity'))
			->from(self::TABLE, 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where($qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		return $qb;
	}//end fileEntitiesQuery()

	/**
	 * One column list of entity-relation-columns.json beside this class, read once
	 * per process: fileEntity (the relation and entity columns a per-file entity
	 * read returns) or anonymisedEntity (what findAnonymisedEntitiesWithBasesForFile()
	 * reads: the file entity columns plus the relation's bases and anonymisation flags).
	 *
	 * @param string $key The list's name.
	 *
	 * @return list<string> The select expressions.
	 */
	private static function selectColumns(string $key): array {
		static $lists = null;
		if ($lists === null) {
			$lists = json_decode((string) file_get_contents(__DIR__ . '/entity-relation-columns.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $lists[$key];
	}//end selectColumns()
}//end class
