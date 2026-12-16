<?php

/**
 * Mapper for entity relations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use InvalidArgumentException;
use DateTime;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DecisionConflictException;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCP\IUser;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Class EntityRelationMapper
 *
 * @method EntityRelation insert(Entity $entity)
 * @method EntityRelation update(Entity $entity)
 * @method EntityRelation insertOrUpdate(Entity $entity)
 * @method EntityRelation delete(Entity $entity)
 * @method EntityRelation findEntity(IQueryBuilder $query)
 * @method EntityRelation[] findAll(int|null $limit=null, int|null $offset=null)
 * @method list<EntityRelation> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<EntityRelation>
 */
class EntityRelationMapper extends QBMapper implements EntityRelationMapperInterface {

	/**
	 * The relation and entity columns a per-file entity read returns.
	 */
	private const FILE_ENTITY_COLUMNS = [
		'r.id as relation_id',
		'r.entity_id',
		'r.position_start',
		'r.position_end',
		'r.confidence',
		'e.type as entity_type',
		'e.value as entity_value',
		'e.category',
	];

	/**
	 * The columns findAnonymisedEntitiesWithBasesForFile() reads: the file
	 * entity columns plus the relation's bases and anonymisation flags.
	 */
	private const ANONYMISED_ENTITY_COLUMNS = [
		'r.id as relation_id',
		'r.entity_id',
		'r.position_start',
		'r.position_end',
		'r.confidence',
		'r.bases',
		'r.skip_anonymization',
		'r.anonymized',
		'r.anonymized_value',
		'e.type as entity_type',
		'e.value as entity_value',
		'e.category',
	];

	/**
	 * The optional fields buildRelationFromRow() sets from a row, in order:
	 * [setter, cast, whether a null value leaves the field unset].
	 */
	private const ROW_FIELDS = [
		'fileId' => ['setFileId', 'int', true],
		'chunkId' => ['setChunkId', 'int', true],
		'objectId' => ['setObjectId', 'int', true],
		'emailId' => ['setEmailId', 'int', true],
		'positionStart' => ['setPositionStart', 'int', false],
		'positionEnd' => ['setPositionEnd', 'int', false],
		'confidence' => ['setConfidence', 'float', false],
		'detectionMethod' => ['setDetectionMethod', 'string', true],
		'context' => ['setContext', '?string', false],
		'role' => ['setRole', '?string', false],
		'anonymized' => ['setAnonymized', 'bool', false],
		'skipAnonymization' => ['setSkipAnonymization', 'bool', false],
		'bases' => ['setBases', 'raw', false],
		'capacity' => ['setCapacity', '?string', true],
		'capacitySource' => ['setCapacitySource', '?string', true],
	];

	/**
	 * Maximum number of expressions allowed in a single SQL IN() list.
	 *
	 * Nextcloud's QueryBuilder refuses more than 1000 expressions in an IN()
	 * list (Oracle limit); exceeding it logs an error and emits an "Undefined
	 * array key 0" PHP warning. Batched id lookups must chunk below this bound.
	 *
	 * @var integer
	 */
	private const MAX_IN_LIST_SIZE = 1000;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param RetainedAuditRowInterface $auditTrailMapper Core's audit-row port (used by updateDecisionMetadata).
	 * @param IUserSession $userSession Session user lookup for audit-trail actor.
	 * @param RecordEventsInterface $entityEvents Announces the decision-metadata write to listeners
	 *                                           (used by updateDecisionMetadata).
	 * @param LoggerInterface $logger Structured log sink.
	 */
	public function __construct(
		IDBConnection $db,
		private readonly RetainedAuditRowInterface $auditTrailMapper,
		private readonly IUserSession $userSession,
		private readonly RecordEventsInterface $entityEvents,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(db: $db, tableName: 'openregister_entity_relations', entityClass: EntityRelation::class);
	}//end __construct()

	/**
	 * Find a single entity relation by its primary id.
	 *
	 * QBMapper exposes `find()` via a `@method` docblock only; concrete
	 * mappers add it themselves when needed. This implementation wraps the
	 * inherited protected `findEntity()` so HTTP/DI callers get a typed
	 * 404 path (`DoesNotExistException`) for unknown ids.
	 *
	 * @param int $id The relation row id.
	 *
	 * @return EntityRelation The matching row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When $id does not resolve.
	 */
	#[\Override]
	public function find(int $id): EntityRelation {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		/*
		 * @var EntityRelation
		 */

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find entity relations by file ID.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return EntityRelation[] Array of entity relations.
	 */
	#[\Override]
	public function findByFileId(int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		return $this->findEntities(query: $qb);
	}//end findByFileId()

	/**
	 * One page of the ids of the files that hold detected entities, ascending.
	 *
	 * For callers that report across every file with entities, such as a
	 * personal data overview: they read page after page with the last file id
	 * they saw until a page comes back shorter than the limit. Ids only: the
	 * caller decides per file whether its reader may see it.
	 *
	 * @param int $afterFileId Only files with an id above this one.
	 * @param int $limit       The page size, 1 to 1000.
	 *
	 * @return int[] The distinct file ids, lowest first.
	 */
	public function findFileIdsWithEntities(int $afterFileId=0, int $limit=500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('file_id')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('file_id'))
			->andWhere($qb->expr()->gt('file_id', $qb->createNamedParameter($afterFileId, IQueryBuilder::PARAM_INT)))
			->orderBy('file_id', 'ASC')
			->setMaxResults(max(1, min($limit, self::MAX_IN_LIST_SIZE)));

		return array_map(
			static fn (array $row): int => (int) ($row['file_id'] ?? 0),
			$this->fetchAllRows(qb: $qb)
		);
	}//end findFileIdsWithEntities()

	/**
	 * One page of the entity relations that carry bases, in id order.
	 *
	 * For callers that walk every recorded basis once, such as an upgrade
	 * step that re-points stored grounds to new codes: they read page after
	 * page with the last id they saw until a page comes back empty.
	 *
	 * @param int $afterId Only relations with an id above this one.
	 * @param int $limit   The page size, 1 to 1000.
	 *
	 * @return EntityRelation[] The relations, lowest id first.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function findWithBases(int $afterId=0, int $limit=500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('bases'))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults(max(1, min($limit, self::MAX_IN_LIST_SIZE)));

		return $this->findEntities(query: $qb);
	}//end findWithBases()

	/**
	 * Find entity relations by entity ID.
	 *
	 * @param int $entityId The entity ID.
	 *
	 * @return EntityRelation[] Array of entity relations.
	 */
	#[\Override]
	public function findByEntityId(int $entityId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_INT)));

		return $this->findEntities(query: $qb);
	}//end findByEntityId()

	/**
	 * Find entity relations with entity details by file ID.
	 *
	 * Returns entity relations joined with entity data for anonymization.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return array Array of entity data with type, value, and relation info.
	 */
	#[\Override]
	public function findEntitiesForFile(int $fileId): array {
		$qb = $this->selectFileEntities(fileId: $fileId);
		$qb->orderBy('r.position_start', 'ASC');

		$result = $qb->executeQuery();
		$entities = $result->fetchAll();
		$result->closeCursor();

		return $entities;
	}//end findEntitiesForFile()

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
		$qb = $this->selectFileEntities(fileId: $fileId);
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
	 */
	#[\Override]
	public function findAnonymisedEntitiesWithBasesForFile(int $fileId): array {
		return array_map(
			fn (array $row): array => $this->normaliseAnonymisedRow(row: $row),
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
		$qb->select(...self::ANONYMISED_ENTITY_COLUMNS)
			->from($this->getTableName(), 'r')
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
	 * Decode the `bases` column and the boolean flags of one anonymised-entity row.
	 *
	 * Doctrine returns `bases` as a JSON string; callers expect an array, or null
	 * when no bases were recorded or the value does not decode to an array. Some
	 * DB drivers return the flags as integers or strings.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return array<string, mixed> The normalised row.
	 */
	private function normaliseAnonymisedRow(array $row): array {
		if (isset($row['bases']) === true && is_string($row['bases']) === true) {
			$row['bases'] = $this->decodeBasesColumn(json: $row['bases']);
		}

		// Normalise boolean-as-int values returned by some DB drivers.
		foreach (['skip_anonymization', 'anonymized'] as $flag) {
			if (isset($row[$flag]) === true) {
				$row[$flag] = (bool)$row[$flag];
			}
		}

		return $row;
	}//end normaliseAnonymisedRow()

	/**
	 * The decoded `bases` column, or null when it is not a JSON array or object.
	 *
	 * @param string $json The stored column value.
	 *
	 * @return array|null The decoded bases.
	 */
	private function decodeBasesColumn(string $json): ?array {
		$decoded = json_decode($json, associative: true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end decodeBasesColumn()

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
	#[\Override]
	public function findEntityIdsByValueForFile(int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct(['e.id', 'e.type', 'e.value'])
			->from($this->getTableName(), 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where($qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		return self::entityIdsByValue(rows: $this->fetchAllRows(qb: $qb));
	}//end findEntityIdsByValueForFile()

	/**
	 * Map entity rows by value to their id and type; the first row of a value wins
	 * and rows without a value are left out.
	 *
	 * @param array<int, array<string, mixed>> $rows The `e.id`, `e.type`, `e.value` rows.
	 *
	 * @return array<string, array{id: int, type: string}> Map keyed by entity value.
	 */
	private static function entityIdsByValue(array $rows): array {
		$map = [];
		foreach ($rows as $row) {
			$value = (string)($row['value'] ?? '');
			if ($value === '' || isset($map[$value]) === true) {
				continue;
			}

			$map[$value] = [
				'id' => (int)($row['id'] ?? 0),
				'type' => (string)($row['type'] ?? ''),
			];
		}

		return $map;
	}//end entityIdsByValue()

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

		return array_map(self::positionRecord(...), $rows);
	}//end findEntityIdsByValueForFiles()

	/**
	 * One relation position row as integers.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{entity_id: int, file_id: int, position_start: int}
	 */
	private static function positionRecord(array $row): array {
		return [
			'entity_id' => (int)($row['entity_id'] ?? 0),
			'file_id' => (int)($row['file_id'] ?? 0),
			'position_start' => (int)($row['position_start'] ?? 0),
		];
	}//end positionRecord()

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
			->from($this->getTableName())
			->where(
				$qb->expr()->in(
					'file_id',
					$qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)
				)
			);

		return $this->fetchAllRows(qb: $qb);
	}//end relationPositionRows()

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
	#[\Override]
	public function existsForFileAtPosition(int $fileId, EntityMention $mention): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)),
					...$this->mentionConditions(qb: $qb, mention: $mention)
				)
			)
			->setMaxResults(1);

		return self::findsAnyRow(qb: $qb);
	}//end existsForFileAtPosition()

	/**
	 * Whether a query finds at least one row.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return bool
	 */
	private static function findsAnyRow(IQueryBuilder $qb): bool {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return ($row !== false);
	}//end findsAnyRow()

	/**
	 * The equality conditions on a mention's entity, chunk and span, in that order.
	 *
	 * @param IQueryBuilder $qb      The query the conditions are for.
	 * @param EntityMention $mention The entity, chunk and span within the chunk.
	 *
	 * @return array<int, mixed> The four conditions.
	 */
	private function mentionConditions(IQueryBuilder $qb, EntityMention $mention): array {
		$columns = [
			'entity_id' => $mention->entityId,
			'chunk_id' => $mention->chunkId,
			'position_start' => $mention->positionStart,
			'position_end' => $mention->positionEnd,
		];
		$conditions = [];
		foreach ($columns as $column => $value) {
			$conditions[] = $qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT));
		}

		return $conditions;
	}//end mentionConditions()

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
	 * @return EntityRelation[] The inserted entities with their generated ids,
	 *                          in the same order as the input.
	 *
	 * @throws \Throwable Any DB error is re-thrown verbatim so the caller's
	 *                    transaction can roll back.
	 */
	#[\Override]
	public function insertBatch(array $rows): array {
		$inserted = [];
		foreach ($rows as $row) {
			$relation = $this->buildRelationFromRow(row: $row);
			$inserted[] = $this->insert(entity: $relation);
		}

		return $inserted;
	}//end insertBatch()

	/**
	 * Materialise an EntityRelation entity from a raw row array.
	 *
	 * Pulled out of `insertBatch` so the field-by-field setter mapping
	 * lives in one place. Unknown keys are silently ignored; missing
	 * required key (`entityId`) trigger an exception via the setter
	 * type-hint. The `openregister_entity_relations` table has no uuid
	 * column — relations are identified by their auto-increment `id`.
	 *
	 * @param array<string, mixed> $row Field values keyed by camelCase setter name.
	 *
	 * @return EntityRelation Populated, ready to insert.
	 */
	private function buildRelationFromRow(array $row): EntityRelation {
		$relation = new EntityRelation();
		$relation->setEntityId((int)$row['entityId']);
		// phpcs:disable CustomSniffs.Functions.NamedParameters -- Entity __call breaks with named args.
		foreach (self::ROW_FIELDS as $field => [$setter, $cast]) {
			if ($this->rowFieldIsSkipped(row: $row, field: $field) === true) {
				continue;
			}

			$relation->$setter($this->castRowValue(value: $row[$field], cast: $cast));
		}

		// phpcs:enable
		$relation->setCreatedAt(new DateTime());
		if (($row['createdAt'] ?? null) !== null) {
			$relation->setCreatedAt($row['createdAt']);
		}

		return $relation;
	}//end buildRelationFromRow()

	/**
	 * Whether a row field is left unset: it is absent, or null where ROW_FIELDS says null means "skip".
	 *
	 * @param array<string, mixed> $row Field values keyed by camelCase setter name.
	 * @param string $field A ROW_FIELDS key.
	 *
	 * @return bool True when the setter is not called.
	 */
	private function rowFieldIsSkipped(array $row, string $field): bool {
		return array_key_exists($field, $row) === false || (self::ROW_FIELDS[$field][2] === true && $row[$field] === null);
	}//end rowFieldIsSkipped()

	/**
	 * A row value cast for its field.
	 *
	 * @param mixed $value The value.
	 * @param string $cast One of int, float, string, ?string, bool or raw.
	 *
	 * @return mixed
	 */
	private function castRowValue(mixed $value, string $cast): mixed {
		if ($value === null && $cast === '?string') {
			return null;
		}

		if ($cast === '?string') {
			return (string)$value;
		}

		return match ($cast) {
			'int' => (int)$value,
			'float' => (float)$value,
			'string' => (string)$value,
			'bool' => (bool)$value,
			default => $value,
		};
	}//end castRowValue()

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
	 *                                                not string: a stringified entity id is a canonical numeric string,
	 *                                                which PHP coerces to an int array key. Map of entity id → the
	 *                                                exact placeholder emitted for it
	 *                                                (e.g. "7" => "[PERSOON: 1]").
	 *
	 * @return int Number of relation rows marked anonymized.
	 */
	#[\Override]
	public function markAsAnonymizedWithPlaceholders(
		int $fileId,
		array $placeholders,
	): int {
		$total = 0;
		foreach ($placeholders as $entityId => $placeholder) {
			$qb = $this->anonymizeUpdate(fileId: $fileId, entityId: (int)$entityId);
			$qb->set('anonymized_value', $qb->createNamedParameter((string)$placeholder));
			$total += $qb->executeStatement();
		}

		return $total;
	}//end markAsAnonymizedWithPlaceholders()

	/**
	 * The update that marks one entity's relation rows in a file anonymized, sparing rows marked skip.
	 *
	 * @param int $fileId   Nextcloud file ID.
	 * @param int $entityId The entity whose rows are marked.
	 *
	 * @return IQueryBuilder The update, without the placeholder it stores.
	 */
	private function anonymizeUpdate(int $fileId, int $entityId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('anonymized', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_INT)))
			->andWhere(
				$qb->expr()->eq('skip_anonymization', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			);
		return $qb;
	}//end anonymizeUpdate()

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
		$qb = $this->selectFileEntities(fileId: $fileId);
		$qb->addSelect('r.bases', 'r.policy_match');
		$qb->andWhere($qb->expr()->eq('r.skip_anonymization', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('r.position_start', 'ASC');

		$result = $qb->executeQuery();
		$entities = $result->fetchAll();
		$result->closeCursor();

		return $entities;
	}//end findEntitiesForAnonymization()

	/**
	 * A select of a file's entity relations joined with their entity's type, value and category.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return IQueryBuilder The select, open for more conditions and an order.
	 */
	private function selectFileEntities(int $fileId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...self::FILE_ENTITY_COLUMNS)
			->from($this->getTableName(), 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where($qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		return $qb;
	}//end selectFileEntities()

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
			->from($this->getTableName(), 'r')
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
	 * Update operator-decision metadata on an EntityRelation row.
	 *
	 * Single audited write path for the two decision-only fields:
	 *   - `bases` (?array) — UUIDs of legal grondslagen
	 *   - `skipAnonymization` (bool) — opt-out from the next anonymise pass
	 *
	 * Strict whitelist: any other key in `$fields` causes a
	 * `CustomValidationException`. Shape validation: `bases` MUST be
	 * null or array<string>; `skipAnonymization` MUST be a bool.
	 *
	 * Diff-aware: if every supplied value matches the current row state,
	 * the method returns the unchanged row and writes NO audit entry
	 * (semantic no-op). Empty `$fields` is also a no-op.
	 *
	 * Otherwise the row is updated and exactly one audit-trail entry is
	 * emitted via the OpenRegister immutable audit subsystem (ADR-022),
	 * capturing the acting user UID (per ADR-005, the UID — NOT the
	 * display name in the structured changed-fields payload), the
	 * timestamp, the subject (table + row id), and only the fields that
	 * actually changed.
	 *
	 * Takes main's DecisionMetadataEdit, or the release's relation, fields and acting user, by name or
	 * by position (a relation in the first slot); an edit wins. The relation, fields and acting user are
	 * also the form the Files port EntityMentionDecisionsInterface declares; a relation that is not the
	 * stored row is read by its id first.
	 *
	 * @param DecisionMetadataEdit|EntityRelationInterface|null $edit       The pre-loaded relation row (callers handle find/404), the fields and
	 *                                                                      the acting user; a relation here is the release's positional `$relation`.
	 * @param array|null                                        $fields     The decision fields to change.
	 * @param IUser|null                                        $actingUser The user making the change.
	 * @param EntityRelationInterface|null                      $relation   The pre-loaded relation row.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @throws CustomValidationException When a whitelist or shape violation
	 *                                   is detected.
	 *
	 * @throws InvalidArgumentException When neither an edit nor a relation and fields is given.
	 */
	#[\Override]
	public function updateDecisionMetadata(
		DecisionMetadataEdit|EntityRelationInterface|null $edit = null,
		array|null $fields = null,
		IUser|null $actingUser = null,
		EntityRelationInterface|null $relation = null,
	): EntityRelation {
		if ($edit instanceof EntityRelationInterface) {
			$relation ??= $edit;
			$edit       = null;
		}

		if ($edit === null) {
			if ($relation === null || $fields === null) {
				throw new InvalidArgumentException('updateDecisionMetadata() needs a relation and fields, or a DecisionMetadataEdit.');
			}

			$edit = new DecisionMetadataEdit(relation: $this->storedRow(relation: $relation), fields: $fields, actingUser: $actingUser);
		}

		self::assertDecisionFieldsValid(fields: $edit->fields);
		return $this->applyDecisionEdit(edit: $edit);
	}//end updateDecisionMetadata()

	/**
	 * Apply a validated decision-metadata edit: change the row, stamp the decider when
	 * the decision changed, and store it with its audit entry. Nothing is written when
	 * nothing changed.
	 *
	 * @param DecisionMetadataEdit $edit The stored relation, the validated fields and the acting user.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 */
	private function applyDecisionEdit(DecisionMetadataEdit $edit): EntityRelation {
		$actingUser    = ($edit->actingUser ?? $this->userSession->getUser());
		$changedFields = self::applyDecisionChanges(relation: $edit->relation, fields: $edit->fields);
		$changedFields += self::applyCapacityConfirmation(relation: $edit->relation, fields: $edit->fields, actingUser: $actingUser);
		if (count($changedFields) === 0) {
			return $edit->relation;
		}

		if (array_key_exists('decision', $changedFields) === true || array_key_exists('skipAnonymization', $changedFields) === true) {
			self::stampDecider(relation: $edit->relation, actingUser: $actingUser);
		}
		$change     = new DecisionMetadataChange(relation: $edit->relation, changedFields: $changedFields, actingUser: $actingUser);
		return $this->recordDecisionChange(change: $change);
	}//end applyDecisionEdit()

	/**
	 * Store a decision-metadata change with its audit entry, then notify listeners.
	 *
	 * Audit-invariant: every persisted state change MUST have an audit-trail
	 * entry. Both writes go in a single transaction so a failed audit INSERT
	 * rolls back the row UPDATE: clients see HTTP 500 instead of an
	 * undetectable audit gap. The event dispatch stays OUTSIDE the
	 * transaction (post-commit, informational; listener failures must not
	 * roll back).
	 *
	 * @param DecisionMetadataChange $change The relation, its changed fields and the acting user.
	 *
	 * @return EntityRelation The stored relation.
	 */
	private function recordDecisionChange(DecisionMetadataChange $change): EntityRelation {
		$this->db->beginTransaction();
		try {
			$relation = $this->update(entity: $change->relation);
			$this->emitDecisionMetadataAuditEntry(relation: $relation, change: $change);
			$this->db->commit();
		} catch (\Throwable $writeError) {
			$this->db->rollBack();
			$message = '[EntityRelationMapper] Transactional decision-metadata write failed, rolled back';
			$this->logDecisionFailure(message: $message, change: $change, error: $writeError);
			throw $writeError;
		}

		$this->notifyDecisionUpdated(relation: $relation, change: $change);
		return $relation;
	}//end recordDecisionChange()

	/**
	 * Tell listeners a relation's decision metadata changed.
	 *
	 * Downstream apps subscribe here (DocuDesk's publication-clearance-via-
	 * anonymise change creates a publicationConsent record whenever
	 * skipAnonymization flips false to true, so the 28-day Woo clock starts at
	 * decision time). A dispatch or listener failure MUST NOT roll back the
	 * persisted change: it is logged and the write stands, same contract as audit.
	 *
	 * @param EntityRelation         $relation The stored relation.
	 * @param DecisionMetadataChange $change   The change that was stored.
	 *
	 * @return void
	 */
	private function notifyDecisionUpdated(EntityRelation $relation, DecisionMetadataChange $change): void {
		try {
			$this->entityEvents->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: $relation, changedFields: $change->changedFields, actingUser: $change->actingUser)
			);
		} catch (\Throwable $dispatchError) {
			$message = '[EntityRelationMapper] Failed to dispatch EntityRelationDecisionUpdatedEvent';
			$this->logDecisionFailure(message: $message, change: $change, error: $dispatchError);
		}
	}//end notifyDecisionUpdated()

	/**
	 * Log a failed decision-metadata write or dispatch with the relation and the changed keys.
	 *
	 * @param string                 $message The log message.
	 * @param DecisionMetadataChange $change  The change being stored.
	 * @param \Throwable             $error   The failure.
	 *
	 * @return void
	 */
	private function logDecisionFailure(string $message, DecisionMetadataChange $change, \Throwable $error): void {
		$this->logger->error(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'relation_id' => (int)$change->relation->getId(),
				'changedKeys' => array_keys($change->changedFields),
				'error' => $error->getMessage(),
			]
		);
	}//end logDecisionFailure()

	/**
	 * Reject decision-metadata fields outside the whitelist or of the wrong shape.
	 *
	 * @param array $fields Subset of whitelist keys with new values.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When a whitelist or shape violation is detected.
	 */
	private static function assertDecisionFieldsValid(array $fields): void {
		$unknown = array_diff(array_keys($fields), ['bases', 'skipAnonymization', 'decision', 'capacity']);
		if (count($unknown) > 0) {
			$first = (string)reset($unknown);
			throw new CustomValidationException(
				message: 'Field not editable: ' . $first,
				errors: ['field' => $first]
			);
		}

		if (array_key_exists('bases', $fields) === true) {
			self::assertBasesShape(bases: $fields['bases']);
		}

		self::assertSkipAndCapacityShape(fields: $fields);
		self::assertDecisionShape(fields: $fields);
	}//end assertDecisionFieldsValid()

	/**
	 * Reject a `skipAnonymization` that is not a boolean or a `capacity` outside the known capacities.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When either shape is wrong.
	 */
	private static function assertSkipAndCapacityShape(array $fields): void {
		self::assertSkipShape(fields: $fields);
		self::assertCapacityShape(fields: $fields);
	}//end assertSkipAndCapacityShape()

	/**
	 * Reject a `skipAnonymization` that is not a boolean.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the shape is wrong.
	 */
	private static function assertSkipShape(array $fields): void {
		if (array_key_exists('skipAnonymization', $fields) === true
			&& is_bool($fields['skipAnonymization']) === false
		) {
			throw new CustomValidationException(
				message: 'Invalid skipAnonymization shape: must be a boolean',
				errors: ['field' => 'skipAnonymization', 'reason' => 'must_be_boolean']
			);
		}
	}//end assertSkipShape()

	/**
	 * Reject a `capacity` outside the known capacities.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the capacity is unknown.
	 */
	private static function assertCapacityShape(array $fields): void {
		if (array_key_exists('capacity', $fields) === true
			&& in_array($fields['capacity'], CapacityPolicy::CAPACITIES, true) === false
		) {
			throw new CustomValidationException(
				message: 'Invalid capacity: must be one of ' . implode(', ', CapacityPolicy::CAPACITIES),
				errors: ['field' => 'capacity', 'reason' => 'unknown_capacity']
			);
		}
	}//end assertCapacityShape()

	/**
	 * Reject a `decision` outside the three decisions, or one that contradicts `skipAnonymization`.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the decision is unknown or contradicts the skip flag.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.1
	 */
	private static function assertDecisionShape(array $fields): void {
		if (array_key_exists('decision', $fields) === false) {
			return;
		}

		if (in_array($fields['decision'], EntityRelation::DECISIONS, true) === false) {
			throw new CustomValidationException(
				message: 'Invalid decision: must be one of ' . implode(', ', EntityRelation::DECISIONS),
				errors: ['field' => 'decision', 'reason' => 'unknown_decision']
			);
		}

		self::assertDecisionMatchesSkip(fields: $fields);
	}//end assertDecisionShape()

	/**
	 * Reject a known `decision` that contradicts a supplied `skipAnonymization`.
	 *
	 * @param array $fields The supplied fields, with a known decision.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the decision contradicts the skip flag.
	 */
	private static function assertDecisionMatchesSkip(array $fields): void {
		$skip = self::skipOf(decision: $fields['decision']);
		if ($skip !== null && array_key_exists('skipAnonymization', $fields) === true && $fields['skipAnonymization'] !== $skip) {
			throw new CustomValidationException(
				message: 'The decision contradicts skipAnonymization',
				errors: ['field' => 'decision', 'reason' => 'contradicts_skip_anonymization']
			);
		}
	}//end assertDecisionMatchesSkip()

	/**
	 * The skip flag a decision stands for, null for `undecided`.
	 *
	 * @param string $decision The decision.
	 *
	 * @return bool|null True to release, false to redact.
	 */
	private static function skipOf(string $decision): ?bool {
		return match ($decision) {
			EntityRelation::DECISION_RELEASE => true,
			EntityRelation::DECISION_REDACT => false,
			default => null,
		};
	}//end skipOf()

	/**
	 * The decision a skip flag stands for.
	 *
	 * @param bool $skip Whether the value is skipped.
	 *
	 * @return string `release` when skipped, else `redact`.
	 */
	private static function decisionOf(bool $skip): string {
		if ($skip === true) {
			return EntityRelation::DECISION_RELEASE;
		}

		return EntityRelation::DECISION_REDACT;
	}//end decisionOf()

	/**
	 * Name the person who took the decision and when; an undecided relation names nobody.
	 *
	 * @param EntityRelation $relation   The relation, updated in place.
	 * @param IUser|null     $actingUser The person deciding.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.1
	 */
	private static function stampDecider(EntityRelation $relation, ?IUser $actingUser): void {
		if ($relation->getRedactionDecision() === EntityRelation::DECISION_UNDECIDED) {
			$relation->setDecidedBy(null);
			$relation->setDecidedAt(null);
			return;
		}

		$relation->setDecidedBy($actingUser?->getUID());
		$relation->setDecidedAt(new DateTime());
	}//end stampDecider()

	/**
	 * Reject a `bases` value that is neither null nor an array of strings.
	 *
	 * @param mixed $bases The supplied bases.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the shape is wrong.
	 */
	private static function assertBasesShape(mixed $bases): void {
		if ($bases !== null && is_array($bases) === false) {
			throw new CustomValidationException(
				message: 'Invalid bases shape: must be null or array of strings',
				errors: ['field' => 'bases', 'reason' => 'must_be_null_or_array_of_strings']
			);
		}

		self::assertBaseElementsAreStrings(bases: $bases ?? []);
	}//end assertBasesShape()

	/**
	 * Reject bases with an element that is not a string.
	 *
	 * @param array $bases The supplied bases.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When an element is not a string.
	 */
	private static function assertBaseElementsAreStrings(array $bases): void {
		foreach ($bases as $element) {
			if (is_string($element) === false) {
				throw new CustomValidationException(
					message: 'Invalid bases shape: array elements must be strings',
					errors: ['field' => 'bases', 'reason' => 'must_be_null_or_array_of_strings']
				);
			}
		}
	}//end assertBaseElementsAreStrings()

	/**
	 * Record a reviewer's confirmation of a person's capacity (REQ-DKP-002): the
	 * capacity applied, who confirmed it and when. Confirming the capacity that
	 * is already applied changes nothing, so the first confirmation is kept.
	 *
	 * @param EntityRelation       $relation   The relation being edited.
	 * @param array<string, mixed> $fields     The validated edit fields.
	 * @param IUser|null           $actingUser The reviewer.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The audited change, empty when nothing changed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.1
	 */
	private static function applyCapacityConfirmation(EntityRelation $relation, array $fields, ?IUser $actingUser): array {
		if (array_key_exists('capacity', $fields) === false || $relation->getCapacityApplied() === $fields['capacity']) {
			return [];
		}

		$change = ['capacityApplied' => ['previous' => $relation->getCapacityApplied(), 'new' => $fields['capacity']]];
		$relation->setCapacityApplied($fields['capacity']);
		$relation->setCapacityConfirmedBy($actingUser?->getUID());
		$relation->setCapacityConfirmedAt(new DateTime());

		return $change;
	}//end applyCapacityConfirmation()

	/**
	 * Apply the supplied decision metadata to the relation and list what changed.
	 *
	 * @param EntityRelation $relation The relation row, updated in place.
	 * @param array $fields Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 */
	private static function applyDecisionChanges(EntityRelation $relation, array $fields): array {
		$changedFields = self::applyBasesAndSkipChanges(relation: $relation, fields: $fields);

		// The decision and the skip flag say the same thing. A flipped flag is a
		// decision, recorded on the row; the change it announces stays the flag.
		if (array_key_exists('decision', $fields) === false) {
			if (array_key_exists('skipAnonymization', $changedFields) === true) {
				$relation->setRedactionDecision(self::decisionOf(skip: $relation->getSkipAnonymization()));
			}

			return $changedFields;
		}

		return $changedFields + self::applyExplicitDecision(relation: $relation, decision: $fields['decision']);
	}//end applyDecisionChanges()

	/**
	 * Apply a supplied decision, and the skip flag it implies, to the relation and list what changed.
	 *
	 * @param EntityRelation $relation The relation row, updated in place.
	 * @param string         $decision The validated decision.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 */
	private static function applyExplicitDecision(EntityRelation $relation, string $decision): array {
		$changedFields = [];
		$skip          = self::skipOf(decision: $decision);
		if ($skip !== null && $relation->getSkipAnonymization() !== $skip) {
			$changedFields['skipAnonymization'] = ['previous' => $relation->getSkipAnonymization(), 'new' => $skip];
			$relation->setSkipAnonymization($skip);
		}

		if ($relation->getRedactionDecision() !== $decision) {
			$changedFields['decision'] = ['previous' => $relation->getRedactionDecision(), 'new' => $decision];
			$relation->setRedactionDecision($decision);
		}

		return $changedFields;
	}//end applyExplicitDecision()

	/**
	 * Apply the supplied `bases` and `skipAnonymization` to the relation and list what changed.
	 *
	 * @param EntityRelation $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 */
	private static function applyBasesAndSkipChanges(EntityRelation $relation, array $fields): array {
		return array_merge(
			self::applyBasesChange(relation: $relation, fields: $fields),
			self::applySkipChange(relation: $relation, fields: $fields)
		);
	}//end applyBasesAndSkipChanges()

	/**
	 * Apply supplied `bases` that differ from the stored ones, and list the change.
	 *
	 * Compare as multiset — same UUIDs in different order is a semantic no-op for
	 * redaction policy. Storage preserves operator-supplied order; only the diff
	 * check normalises.
	 *
	 * @param EntityRelation $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The change, or nothing.
	 */
	private static function applyBasesChange(EntityRelation $relation, array $fields): array {
		if (array_key_exists('bases', $fields) === false
			|| self::basesAreEqual(a: $relation->getBases(), b: $fields['bases']) === true
		) {
			return [];
		}

		$change = ['bases' => ['previous' => $relation->getBases(), 'new' => $fields['bases']]];
		$relation->setBases($fields['bases']);
		return $change;
	}//end applyBasesChange()

	/**
	 * Apply a supplied `skipAnonymization` that differs from the stored one, and list the change.
	 *
	 * @param EntityRelation $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The change, or nothing.
	 */
	private static function applySkipChange(EntityRelation $relation, array $fields): array {
		if (array_key_exists('skipAnonymization', $fields) === false
			|| $relation->getSkipAnonymization() === $fields['skipAnonymization']
		) {
			return [];
		}

		$change = ['skipAnonymization' => ['previous' => $relation->getSkipAnonymization(), 'new' => $fields['skipAnonymization']]];
		$relation->setSkipAnonymization($fields['skipAnonymization']);
		return $change;
	}//end applySkipChange()

	/**
	 * Multiset-equality on two `bases` values.
	 *
	 * Distinguishes the four nullability/empty cases that callers care about:
	 *   - null vs null → equal (both "no bases")
	 *   - null vs [] → NOT equal (different intent: "unset" vs "explicitly empty")
	 *   - [a, b] vs [b, a] → equal (order-insensitive for redaction policy)
	 *   - [a, b, a] vs [b, a] → equal (duplicates collapsed)
	 *
	 * Storage preserves operator-supplied order + duplicates; only the
	 * diff check normalises. Used by `updateDecisionMetadata` to avoid
	 * spurious audit entries on cosmetic reorderings.
	 *
	 * @param array|null $a First value.
	 * @param array|null $b Second value.
	 *
	 * @return bool True when the two values represent the same redaction policy.
	 */
	private static function basesAreEqual(?array $a, ?array $b): bool {
		// Both null is equal; exactly one null is not.
		if ($a === null || $b === null) {
			return $a === $b;
		}

		$normA = array_values(array_unique($a, SORT_STRING));
		$normB = array_values(array_unique($b, SORT_STRING));
		sort($normA);
		sort($normB);
		return $normA === $normB;
	}//end basesAreEqual()

	/**
	 * Emit one audit-trail entry summarising a decision-metadata write.
	 *
	 * The AuditTrail entity's `object`, `objectUuid`, `register`, `schema`
	 * fields are designed around ObjectEntity rows; EntityRelation is a
	 * non-ObjectEntity table, so we set those nullable fields to null and
	 * encode the subject (table + row id) inside the `changed` JSON
	 * payload alongside the per-field diff.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields and the acting user (already resolved to the session user).
	 *
	 * @return void
	 */
	private function emitDecisionMetadataAuditEntry(EntityRelation $relation, DecisionMetadataChange $change): void {
		$userId = ($change->actingUser?->getUID() ?? 'system');

		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(\Symfony\Component\Uid\Uuid::v4()->toRfc4122());
		$auditTrail->setAction('entity_relation_decision_updated');
		$auditTrail->setUser($userId);
		// ADR-005: actor is the UID only. Display name is PII; do not
		// persist it on entity-relation decision audit entries.
		$auditTrail->setUserName(null);
		$auditTrail->setCreated(new DateTime());
		$auditTrail->setChanged(self::decisionAuditChanged(relation: $relation, change: $change));

		$this->auditTrailMapper->insert($auditTrail);
	}//end emitDecisionMetadataAuditEntry()

	/**
	 * The `changed` payload of a decision audit entry: the subject (table and row id) and the per-field diff.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields.
	 *
	 * @return array{subjectType: string, subjectId: int, fields: array}
	 */
	private static function decisionAuditChanged(EntityRelation $relation, DecisionMetadataChange $change): array {
		return [
			'subjectType' => 'openregister_entity_relations',
			'subjectId' => (int)$relation->getId(),
			'fields' => $change->changedFields,
		];
	}//end decisionAuditChanged()

	/**
	 * Link a relation to its current decision object.
	 *
	 * The decision itself (who, when, verdict, note) is its own object in
	 * `openregister_decisions` (decision 197); the relation only points at it.
	 * The audit trail of the verdict stays with `updateDecisionMetadata()`.
	 *
	 * With `$guarded`, the link is a compare-and-swap: it is written only while
	 * the stored link is still `$expectedUuid` (null: none), so two reviewers
	 * taking a first decision at once cannot both link theirs.
	 *
	 * A relation that is not the stored row (the Files port takes the Kernel EntityRelationInterface) is
	 * read by its id first.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param string $decisionUuid The decision's uuid.
	 * @param string|null $expectedUuid The link the caller read before deciding; only read when guarded.
	 * @param bool $guarded Whether to write only while the stored link is still `$expectedUuid`.
	 *
	 * @return EntityRelation The stored relation.
	 *
	 * @throws DecisionConflictException When guarded and the stored link changed in the meantime.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The default keeps every unguarded caller unchanged; the guard is one
	 * extra statement, not a second behaviour.
	 */
	#[\Override]
	public function linkDecision(
		EntityRelationInterface $relation,
		string $decisionUuid,
		?string $expectedUuid = null,
		bool $guarded = false,
	): EntityRelation {
		$relation = $this->storedRow(relation: $relation);
		if ($guarded === true) {
			$this->swapStoredLink(qb: $this->decisionLinkUpdate(relation: $relation, decisionUuid: $decisionUuid), expectedUuid: $expectedUuid);
		}

		$relation->setDecisionUuid($decisionUuid);

		return $this->update(entity: $relation);
	}//end linkDecision()

	/**
	 * The stored row behind a relation: the relation itself when it is one, else the row with its id.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return EntityRelation The stored row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a relation that is not the row names no stored id.
	 */
	private function storedRow(EntityRelationInterface $relation): EntityRelation {
		if ($relation instanceof EntityRelation) {
			return $relation;
		}

		return $this->find(id: (int)$relation->getId());
	}//end storedRow()

	/**
	 * The update that points one relation at a decision, before its guard.
	 *
	 * @param EntityRelation $relation     The relation.
	 * @param string         $decisionUuid The decision's uuid.
	 *
	 * @return IQueryBuilder The update.
	 */
	private function decisionLinkUpdate(EntityRelation $relation, string $decisionUuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('decision_uuid', $qb->createNamedParameter($decisionUuid))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($relation->getId(), IQueryBuilder::PARAM_INT)));

		return $qb;
	}//end decisionLinkUpdate()

	/**
	 * Run a link update only while the stored link is still the expected one.
	 *
	 * @param IQueryBuilder $qb           The link update.
	 * @param string|null   $expectedUuid The link the caller read before deciding (null: none).
	 *
	 * @return void
	 *
	 * @throws DecisionConflictException When the stored link changed in the meantime.
	 */
	private function swapStoredLink(IQueryBuilder $qb, ?string $expectedUuid): void {
		$qb->andWhere($this->storedLinkIs(qb: $qb, expectedUuid: $expectedUuid));

		if ($qb->executeStatement() === 0) {
			throw new DecisionConflictException(message: 'The relation was decided by somebody else in the meantime.');
		}
	}//end swapStoredLink()

	/**
	 * The condition "the stored decision link is still what the caller read".
	 *
	 * @param IQueryBuilder $qb The query builder the condition is for.
	 * @param string|null $expectedUuid The link the caller read; null or empty means none.
	 *
	 * @return ICompositeExpression|string The condition for `andWhere()`.
	 */
	private function storedLinkIs(IQueryBuilder $qb, ?string $expectedUuid): ICompositeExpression|string {
		if ($expectedUuid !== null && $expectedUuid !== '') {
			return $qb->expr()->eq('decision_uuid', $qb->createNamedParameter($expectedUuid));
		}

		return $qb->expr()->orX($qb->expr()->isNull('decision_uuid'), $qb->expr()->eq('decision_uuid', $qb->createNamedParameter('')));
	}//end storedLinkIs()
}//end class
