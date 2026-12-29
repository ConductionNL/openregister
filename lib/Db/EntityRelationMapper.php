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

use InvalidArgumentException;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DecisionConflictException;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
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
	 * Validates and applies decision-metadata edits.
	 *
	 * @var EntityRelationDecisionRules
	 */
	private readonly EntityRelationDecisionRules $decisionRules;

	/**
	 * Stores a validated decision-metadata edit with its audit entry and event.
	 *
	 * @var EntityRelationDecisionWriter
	 */
	private readonly EntityRelationDecisionWriter $decisionWriter;

	/**
	 * Shapes insert rows and the raw rows of the per-file reads.
	 *
	 * @var EntityRelationRows
	 */
	private readonly EntityRelationRows $rows;

	/**
	 * The per-file reads, whose file-entity select findEntitiesForFile() shares.
	 *
	 * @var EntityRelationRedactionReads
	 */
	private readonly EntityRelationRedactionReads $reads;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                 $db          Database connection.
	 * @param EntityRelationDecisionNotices $notices     Core's audit-row port and the announcer of the
	 *                                                   decision-metadata write (used by updateDecisionMetadata).
	 * @param IUserSession                  $userSession Session user lookup for audit-trail actor.
	 * @param LoggerInterface               $logger      Structured log sink.
	 */
	public function __construct(
		IDBConnection $db,
		EntityRelationDecisionNotices $notices,
		IUserSession $userSession,
		LoggerInterface $logger,
	) {
		parent::__construct(db: $db, tableName: 'openregister_entity_relations', entityClass: EntityRelation::class);
		$this->decisionRules  = new EntityRelationDecisionRules();
		$this->rows           = new EntityRelationRows();
		$this->reads          = new EntityRelationRedactionReads(db: $db);
		$this->decisionWriter = new EntityRelationDecisionWriter(
			store: new EntityRelationDecisionStore(mapper: $this, db: $db),
			notices: $notices,
			userSession: $userSession,
			logger: $logger,
		);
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
		$qb = $this->reads->fileEntitiesQuery(fileId: $fileId);
		$qb->orderBy('r.position_start', 'ASC');

		$result = $qb->executeQuery();
		$entities = $result->fetchAll();
		$result->closeCursor();

		return $entities;
	}//end findEntitiesForFile()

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
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function insertBatch(array $rows): array {
		$inserted = [];
		foreach ($rows as $row) {
			$relation = $this->rows->fromInsertRow(row: $row);
			$inserted[] = $this->insert(entity: $relation);
		}

		return $inserted;
	}//end insertBatch()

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
	 * Takes a DecisionMetadataEdit, or a relation, fields and acting user, by name or by position; an edit wins.
	 * The relation, fields and acting user are also the form the Files port EntityMentionDecisionsInterface declares; a relation that is not the
	 * stored row is read by its id first.
	 *
	 * @param DecisionMetadataEdit|EntityRelationInterface|null $relation   The pre-loaded relation row (callers handle find/404), or a complete edit.
	 * @param array|null                                        $fields     The decision fields to change.
	 * @param IUser|null                                        $actingUser The user making the change.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @throws CustomValidationException When a whitelist or shape violation
	 *                                   is detected.
	 *
	 * @throws InvalidArgumentException When neither an edit nor a relation and fields is given.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function updateDecisionMetadata(
		DecisionMetadataEdit|EntityRelationInterface|null $relation = null,
		array|null $fields = null,
		IUser|null $actingUser = null,
	): EntityRelation {
		$edit = $relation;
		if ($edit instanceof DecisionMetadataEdit === false) {
			if ($relation === null || $fields === null) {
				throw new InvalidArgumentException('updateDecisionMetadata() needs a relation and fields, or a DecisionMetadataEdit.');
			}

			$edit = new DecisionMetadataEdit(relation: $this->storedRow(relation: $relation), fields: $fields, actingUser: $actingUser);
		}

		$this->decisionRules->assertDecisionFieldsValid(fields: $edit->fields);
		return $this->decisionWriter->apply(edit: $edit);
	}//end updateDecisionMetadata()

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
