<?php

/**
 * OpenRegister ManualEntityService.
 *
 * Orchestrates the operator-supplied manual-entity flow specced in
 * `manual-entity-anonymisation`:
 *
 *   - lookup-or-create the catalogue entry for (value, type),
 *   - chunk-aware string-match the file's extracted text,
 *   - insert one EntityRelation row per occurrence,
 *   - write audit-trail rows,
 *   - atomic per call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use OCP\IDBConnection;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Single point of truth for the file-scoped manual-entity write path.
 *
 * Public surface is one method: `addManualEntity`. Tests cover happy /
 * reuse / idempotent / zero-match / file-not-extracted / RBAC-denied
 * paths against this surface.
 */
class ManualEntityService {
	/**
	 * Fallback chunk overlap (chars) used only when a file's persisted
	 * chunks carry no `overlap_size` (legacy rows written before the field
	 * existed). The effective overlap is normally read per-file from the
	 * chunk rows so it tracks whatever `chunk_overlap` the extractor used;
	 * see {@see TextExtractionService::DEFAULT_CHUNK_OVERLAP} for the
	 * matching default. Needles longer than the effective overlap cannot be
	 * reliably matched per-chunk and are rejected by `ChunkTextMatcher`.
	 */
	private const FALLBACK_CHUNK_OVERLAP_CHARS = 200;

	/**
	 * The fixed columns of an operator-marked relation row, in insert order.
	 */
	private const MANUAL_RELATION_FLAGS = [
		'detectionMethod' => DetectionMethod::MANUAL,
		'role' => 'anonymisable',
		'confidence' => 1.0,
		'anonymized' => false,
		'skipAnonymization' => false,
	];

	/**
	 * Source-type tag used by `ChunkMapper::findBySource` for file-
	 * scoped chunks. Mirrors the convention already in use across
	 * `TextExtractionService`, `FileSidebarService`, etc.
	 */
	private const CHUNK_SOURCE_TYPE = 'file';

	/**
	 * Catalogue mapper.
	 *
	 * @var GdprEntityMapperInterface
	 */
	private readonly GdprEntityMapperInterface $gdprEntityMapper;

	/**
	 * Relation mapper.
	 *
	 * @var EntityRelationMapperInterface
	 */
	private readonly EntityRelationMapperInterface $entityRelationMapper;

	/**
	 * Chunk reader for the target file.
	 *
	 * @var ChunkSourceReaderInterface
	 */
	private readonly ChunkSourceReaderInterface $chunkMapper;

	/**
	 * Chunk-aware string-match utility.
	 *
	 * @var ChunkTextMatcher
	 */
	private readonly ChunkTextMatcher $matcher;

	/**
	 * Audit-trail persistence.
	 *
	 * @var AuditRowInsertInterface
	 */
	private readonly AuditRowInsertInterface $auditTrailMapper;


	/**
	 * Connection for explicit transaction control.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * The object an object's file belongs to, and that object's file rules.
	 *
	 * @var ManualEntityRecording
	 */
	private readonly ManualEntityRecording $recording;

	/**
	 * Structured log sink for write-access failures and forensic context on rollback paths.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The organisation a new entity belongs to.
	 *
	 * @var EntityOrganisationResolverInterface|null
	 */
	private readonly ?EntityOrganisationResolverInterface $entityOrganisation;

	/**
	 * The capacity suggestion for a marked person (REQ-DKP-001).
	 *
	 * @var PersonCapacity|null
	 */
	private readonly ?PersonCapacity $personCapacity;

	/**
	 * The check that the acting user may write the target file.
	 *
	 * @var ManualEntityFileAccess
	 */
	private readonly ManualEntityFileAccess $fileAccess;

	/**
	 * Constructor.
	 *
	 * @param ManualEntityCatalogue $catalogue The entity catalogue, relation and chunk mappers and the chunk text matcher
	 * @param ManualEntityRecording $recording The audit trail mapper, the root folder and the database connection
	 * @param ManualEntityContext   $context   The log sink, and the organisation and capacity a new entity is stamped with
	 */
	public function __construct(
		ManualEntityCatalogue $catalogue,
		ManualEntityRecording $recording,
		ManualEntityContext $context,
	) {
		$this->assignCatalogue(catalogue: $catalogue);
		$this->auditTrailMapper = $recording->auditTrailMapper;
		$this->db = $recording->db;
		$this->recording = $recording;
		$this->logger = $context->logger;
		$this->entityOrganisation = $context->entityOrganisation;
		$this->personCapacity = $context->personCapacity;
		$this->fileAccess = new ManualEntityFileAccess(recording: $recording, logger: $context->logger);
	}//end __construct()

	/**
	 * Take the entity, relation and chunk mappers and the matcher from the catalogue.
	 *
	 * @param ManualEntityCatalogue $catalogue The mappers and matcher.
	 *
	 * @return void
	 */
	private function assignCatalogue(ManualEntityCatalogue $catalogue): void {
		$this->gdprEntityMapper = $catalogue->gdprEntityMapper;
		$this->entityRelationMapper = $catalogue->entityRelationMapper;
		$this->chunkMapper = $catalogue->chunkMapper;
		$this->matcher = $catalogue->matcher;
	}//end assignCatalogue()

	/**
	 * Add an operator-supplied manual entity to a file.
	 *
	 * See the spec for the full contract. High-level flow:
	 *
	 *   1. Verify the actor has write access to the file (throws on denial).
	 *   2. Fetch the file's chunks; if none → throw `ManualEntityException(REASON_FILE_NOT_EXTRACTED)`.
	 *   3. Begin transaction.
	 *   4. Lookup-or-create the catalogue entry for (value, type).
	 *   5. Run the chunk-aware matcher.
	 *   6. For each match: probe `existsForFileAtPosition`; skip if exists, else buffer.
	 *   7. Batch-insert the buffered relation rows.
	 *   8. Write audit-trail entries.
	 *   9. Commit. On any exception in steps 4-8, rollback and re-throw.
	 *
	 * @param ManualEntityRequest $request The file, the operator-supplied value and type,
	 *                                     the match options and the acting user (already
	 *                                     authenticated upstream).
	 *
	 * @return ManualEntityResult The persisted entity + relation rows + match counts.
	 *
	 * @throws ManualEntityException For orchestration-layer failures (file not extracted,
	 *                               regex compile failure, audit-write failure, etc.).
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function addManualEntity(ManualEntityRequest $request): ManualEntityResult {
		$this->fileAccess->assertWritable(request: $request);

		// Run the matcher BEFORE opening the transaction: a regex compile
		// failure aborts the operation without any DB writes to roll back.
		return $this->persistMatches(request: $request, found: $this->matchFileChunks(request: $request));

	}//end addManualEntity()

	/**
	 * Run the chunk-aware matcher over the file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return FileChunkMatches The matches, and the organisation of the file's chunks.
	 *
	 * @throws ManualEntityException When the file has no chunks or the needle cannot be compiled.
	 */
	private function matchFileChunks(ManualEntityRequest $request): FileChunkMatches {
		$chunks = $this->extractedChunks(request: $request);

		return new FileChunkMatches(
			matches: $this->searchChunks(request: $request, chunks: $chunks),
			organisation: $this->chunkOrganisation(chunks: $chunks)
		);

	}//end matchFileChunks()

	/**
	 * The file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array The chunks, never empty.
	 *
	 * @throws ManualEntityException When the file has no chunks.
	 */
	private function extractedChunks(ManualEntityRequest $request): array {
		$chunks = $this->chunkMapper->findBySource(
			sourceType: self::CHUNK_SOURCE_TYPE,
			sourceId: $request->fileId
		);
		if (empty($chunks) === true) {
			throw new ManualEntityException(
				reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				message: sprintf('File %d has no extracted chunks; run text extraction first.', $request->fileId)
			);
		}

		return $chunks;

	}//end extractedChunks()

	/**
	 * The organisation a new entity belongs to: that of the file's chunks, else the adding user's.
	 *
	 * @param array $chunks The file's chunks (not empty).
	 *
	 * @return string|null The organisation.
	 */
	private function chunkOrganisation(array $chunks): ?string {
		$organisation = $chunks[0]->getOrganisation();
		if ($this->entityOrganisation !== null) {
			$organisation = $this->entityOrganisation->forSource(sourceOrganisation: $organisation);
		}

		return $organisation;

	}//end chunkOrganisation()

	/**
	 * Run the matcher over the chunks.
	 *
	 * Derives the effective overlap from the file's own chunks so the
	 * matcher's needle-length bound and cross-boundary invariant track
	 * whatever `chunk_overlap` the extractor actually used (the value is
	 * persisted per chunk). Falls back to the default only for legacy
	 * rows that predate the `overlap_size` column.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param array               $chunks  The file's chunks (not empty).
	 *
	 * @return array<int, array{chunkId: int, positionStart: int, positionEnd: int, context: string}> The matches.
	 *
	 * @throws ManualEntityException When the needle cannot be compiled.
	 */
	private function searchChunks(ManualEntityRequest $request, array $chunks): array {
		$chunkOverlap = $chunks[0]->getOverlapSize();
		if ($chunkOverlap <= 0) {
			$chunkOverlap = self::FALLBACK_CHUNK_OVERLAP_CHARS;
		}

		try {
			return $this->matcher->search(search: new ChunkSearch(chunks: $chunks, request: $request, chunkOverlap: $chunkOverlap));
		} catch (ChunkMatcherException $e) {
			// Both `value_too_long` and `regex_compile_failure` map to
			// `regex_compile_failure`; the controller does not distinguish them.
			throw new ManualEntityException(
				reason: ManualEntityException::REASON_REGEX_COMPILE_FAILURE,
				message: $e->getMessage(),
				previous: $e
			);
		}

	}//end searchChunks()

	/**
	 * Write the catalogue entry, the relation rows and the audit rows in one transaction.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param FileChunkMatches    $found   The matcher output and the organisation of the file's chunks.
	 *
	 * @return ManualEntityResult The persisted entity, relation rows and match counts.
	 *
	 * @throws ManualEntityException When any write fails; the transaction is rolled back.
	 */
	private function persistMatches(ManualEntityRequest $request, FileChunkMatches $found): ManualEntityResult {
		$this->db->beginTransaction();
		try {
			$result = $this->writeEntityAndRelations(request: $request, found: $found);
			$this->writeAuditTrails(request: $request, result: $result);

			$this->db->commit();
		} catch (Throwable $error) {
			$this->db->rollBack();
			if ($error instanceof ManualEntityException) {
				throw $error;
			}

			throw $this->transactionFailure(request: $request, error: $error);
		}//end try

		return $result;

	}//end persistMatches()

	/**
	 * Look up or create the catalogue entry and insert a relation row per new match position.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param FileChunkMatches    $found   The matcher output and the organisation of the file's chunks.
	 *
	 * @return ManualEntityResult The persisted entity, relation rows and match counts.
	 */
	private function writeEntityAndRelations(ManualEntityRequest $request, FileChunkMatches $found): ManualEntityResult {
		[$entity, $entityWasNew] = $this->lookupOrCreateEntity(request: $request, organisation: $found->organisation);
		$placement = new EntityPlacement(fileId: $request->fileId, entity: $entity);
		[$insertedRelations, $matchesSkipped] = $this->createRelationsForMatches(placement: $placement, matches: $found->matches);

		return new ManualEntityResult(
			entity: $entity,
			entityWasNew: $entityWasNew,
			relations: $insertedRelations,
			matchesSkipped: $matchesSkipped
		);

	}//end writeEntityAndRelations()

	/**
	 * Log a failed transactional write and wrap it as an internal error.
	 *
	 * ADR-005: the exception message and trace are NOT logged. Both can
	 * surface the operator-supplied `value` (PII): getTraceAsString()
	 * formats call-frame arguments, and a DB driver may embed bound
	 * parameters into the wrapped exception's message. Only PII-safe
	 * structural fields are recorded; the audit trail (ADR-022 forensic
	 * exception) is the sole place `value` lives.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param Throwable $error The root cause.
	 *
	 * @return ManualEntityException The exception to throw.
	 */
	private function transactionFailure(ManualEntityRequest $request, Throwable $error): ManualEntityException {
		$this->logger->error(
			'[ManualEntityService] Transactional manual-entity write failed; rolled back',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request) + self::errorFields(error: $error)
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_INTERNAL_ERROR,
			message: 'Transactional manual-entity write failed: ' . $error->getMessage(),
			previous: $error
		);

	}//end transactionFailure()

	/**
	 * The PII-safe structural fields of an error: its class, code and location, never its message.
	 *
	 * @param Throwable $error The error.
	 *
	 * @return array{errorClass: string, errorCode: int|string, errorLocation: string}
	 */
	private static function errorFields(Throwable $error): array {
		return [
			'errorClass' => $error::class,
			'errorCode' => $error->getCode(),
			'errorLocation' => $error->getFile() . ':' . $error->getLine(),
		];

	}//end errorFields()

	/**
	 * The file id and acting user the access log lines carry.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array{fileId: int, actor: string}
	 */
	private function actorFields(ManualEntityRequest $request): array {
		return [
			'fileId' => $request->fileId,
			'actor' => $request->actor->getUID(),
		];

	}//end actorFields()

	/**
	 * Find an existing catalogue row by (value, type) or create a new one.
	 *
	 * Category is always derived server-side from `$type` via
	 * `EntityRecognitionHandler::getCategoryForType()` so the catalogue
	 * stays consistent with detector-produced rows. The
	 * `oc_openregister_entities.category` column is NOT NULL with no
	 * default — every insert path MUST set it. Operator override on
	 * category is intentionally not exposed in v1 of this endpoint;
	 * future work can add a `?string $category` parameter back if a
	 * concrete use case emerges.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input: the entity value and type tag.
	 * @param string|null         $organisation The organisation the entity is looked up in and stamped with.
	 *
	 * @return array{0: GdprEntity, 1: bool} Tuple of (entity, wasNewlyInserted).
	 */
	private function lookupOrCreateEntity(ManualEntityRequest $request, ?string $organisation=null): array {
		$existing = $this->gdprEntityMapper->findOneInOrganisation(
			value: $request->value,
			type: $request->type,
			organisation: $organisation
		);
		if ($existing !== null) {
			return [$existing, false];
		}

		$entity = $this->gdprEntityMapper->insert(self::newEntity(request: $request, organisation: $organisation));
		return [$entity, true];
	}//end lookupOrCreateEntity()

	/**
	 * A new, not yet inserted catalogue row.
	 *
	 * Mirrors the detector flow's column population
	 * (see `EntityRecognitionHandler::findOrCreateEntity`) — the
	 * `category`, `detected_at`, and `updated_at` columns are all
	 * NOT NULL without defaults; every insert path must set them.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input: the entity value and type tag.
	 * @param string|null         $organisation The organisation the entity is stamped with.
	 *
	 * @return GdprEntity The new row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityRecognitionHandler is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function newEntity(ManualEntityRequest $request, ?string $organisation): GdprEntity {
		$now = new DateTime();
		$entity = new GdprEntity();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setOrganisation($organisation);
		$entity->setValue($request->value);
		$entity->setType($request->type);
		$entity->setCategory(EntityRecognitionHandler::getCategoryForType(type: $request->type));
		$entity->setDetectedAt($now);
		$entity->setUpdatedAt($now);

		return $entity;
	}//end newEntity()

	/**
	 * For each match position, insert a new relation row unless one
	 * already exists at exactly that position.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relations point to.
	 * @param array<int, array{chunkId: int, positionStart: int, positionEnd: int, context: string}> $matches Output of `ChunkTextMatcher::match`.
	 *
	 * @return array{0: EntityRelation[], 1: int} Tuple of (insertedRelations, matchesSkipped).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function createRelationsForMatches(EntityPlacement $placement, array $matches): array {
		$rowsToInsert = [];
		foreach ($matches as $match) {
			$row = $this->newRelationRow(placement: $placement, match: $match);
			if ($row !== null) {
				$rowsToInsert[] = $row;
			}
		}

		$rowsToInsert = $this->withCapacitySuggestions(placement: $placement, rows: $rowsToInsert);
		$inserted     = $this->entityRelationMapper->insertBatch(rows: $rowsToInsert);
		return [$inserted, count($matches) - count($rowsToInsert)];
	}//end createRelationsForMatches()

	/**
	 * The rows with the capacity suggested for a marked person added, each from its own context.
	 *
	 * Rows for any other entity type come back unchanged.
	 *
	 * @param EntityPlacement            $placement The file and the catalogue entry the rows point to.
	 * @param array<int, array<string, mixed>> $rows      The relation rows to insert, each with its `context`.
	 *
	 * @return array<int, array<string, mixed>> The rows to insert.
	 */
	private function withCapacitySuggestions(EntityPlacement $placement, array $rows): array {
		$suggest = $this->capacitySuggester(entity: $placement->entity);
		if ($suggest === null) {
			return $rows;
		}

		$value = (string) $placement->entity->getValue();
		return array_map(
			static fn (array $row): array => $row + $suggest($value, (string) $row['context']),
			$rows
		);
	}//end withCapacitySuggestions()

	/**
	 * The relation row for one match, or null when a relation already exists at that position.
	 *
	 * The caller adds the capacity suggestion for a marked person.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relation points to.
	 * @param array{chunkId: int, positionStart: int, positionEnd: int, context: string} $match One matcher result.
	 *
	 * @return array<string, mixed>|null The row to insert, or null to skip the match.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function newRelationRow(EntityPlacement $placement, array $match): array|null {
		$mention = EntityMention::atMatch(entityId: $placement->entityId(), match: $match);
		if ($this->entityRelationMapper->existsForFileAtPosition(fileId: $placement->fileId, mention: $mention) === true) {
			return null;
		}

		return self::manualRelationRow(placement: $placement, match: $match);
	}//end newRelationRow()

	/**
	 * The relation row an operator-marked match is inserted as.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relation points to.
	 * @param array{chunkId: int, positionStart: int, positionEnd: int, context: string} $match One matcher result.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function manualRelationRow(EntityPlacement $placement, array $match): array {
		$mention  = EntityMention::atMatch(entityId: $placement->entityId(), match: $match);
		$position = [
			'entityId' => $mention->entityId,
			'fileId' => $placement->fileId,
			'chunkId' => $mention->chunkId,
			'positionStart' => $mention->positionStart,
			'positionEnd' => $mention->positionEnd,
			'context' => $match['context'],
		];

		return $position + self::MANUAL_RELATION_FLAGS + ['createdAt' => new DateTime()];

	}//end manualRelationRow()

	/**
	 * The capacity suggester for a marked PERSON, as detection gives one (REQ-DKP-001); null for any other type.
	 *
	 * @param GdprEntity $entity The marked entity.
	 *
	 * @return callable|null The suggester, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.3
	 */
	private function capacitySuggester(GdprEntity $entity): ?callable {
		if ($this->personCapacity === null || $entity->getType() !== EntityVocabulary::ENTITY_TYPE_PERSON) {
			return null;
		}

		return $this->personCapacity->forBatch();
	}//end capacitySuggester()

	/**
	 * Write the per-operation audit-trail rows.
	 *
	 * Two action types per the spec:
	 *   - `entity_create`: only when a NEW catalogue row was inserted.
	 *   - `entity_relations_batch_create`: every call (records operator intent
	 *     even when zero matches).
	 *
	 * PII rule: ADR-005 keeps the operator-supplied `value` out of HTTP
	 * logs and error responses. The audit trail is the explicit forensic
	 * exception per ADR-022, so `value` is allowed here.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult $result The persisted entity and relation rows.
	 *
	 * @return void
	 */
	private function writeAuditTrails(ManualEntityRequest $request, ManualEntityResult $result): void {
		$now = new DateTime();

		if ($result->entityWasNew === true) {
			// The audit row reads the category from the entity, so the
			// server-derived value is recorded verbatim.
			$entityAudit = $this->newAuditRow(request: $request, created: $now);
			$entityAudit->setAction('entity_create');
			$entityAudit->setChanged(self::entityCreateChange(request: $request, result: $result));
			$this->auditTrailMapper->insert($entityAudit);
		}

		$batchAudit = $this->newAuditRow(request: $request, created: $now);
		$batchAudit->setAction('entity_relations_batch_create');
		$batchAudit->setChanged(self::batchCreateChange(request: $request, result: $result));
		$this->auditTrailMapper->insert($batchAudit);

	}//end writeAuditTrails()

	/**
	 * The `changed` payload of the `entity_create` audit row.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult  $result  The persisted entity and relation rows.
	 *
	 * @return array<string, mixed>
	 */
	private static function entityCreateChange(ManualEntityRequest $request, ManualEntityResult $result): array {
		return [
			'subjectType' => 'openregister_entities',
			'subjectId' => (int)$result->entity->getId(),
			'fields' => [
				'value' => $request->value,
				'type' => $request->type,
				'category' => $result->entity->getCategory(),
			],
		];

	}//end entityCreateChange()

	/**
	 * The `changed` payload of the `entity_relations_batch_create` audit row.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult  $result  The persisted entity and relation rows.
	 *
	 * @return array<string, mixed>
	 */
	private static function batchCreateChange(ManualEntityRequest $request, ManualEntityResult $result): array {
		return [
			'subjectType' => 'openregister_files',
			'subjectId' => $request->fileId,
			'fields' => [
				'value' => $request->value,
				'type' => $request->type,
				'fileId' => $request->fileId,
				'detectionMethod' => DetectionMethod::MANUAL,
				'matchCount' => (count($result->relations) + $result->matchesSkipped),
				'matchesSkipped' => $result->matchesSkipped,
				'relationIds' => self::relationIds(result: $result),
			],
		];

	}//end batchCreateChange()

	/**
	 * The ids of the relation rows created.
	 *
	 * @param ManualEntityResult $result The persisted entity and relation rows.
	 *
	 * @return list<int>
	 */
	private static function relationIds(ManualEntityResult $result): array {
		return array_map(
			static fn (EntityRelation $r): int => (int)$r->getId(),
			$result->relations
		);

	}//end relationIds()

	/**
	 * A new audit row stamped with a fresh uuid, the actor's UID and the given time.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param DateTime $created The creation time shared by the rows of one call.
	 *
	 * @return AuditTrail The unsaved row.
	 */
	private function newAuditRow(ManualEntityRequest $request, DateTime $created): AuditTrail {
		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		$row->setUser($request->actor->getUID());
		$row->setUserName(null);
		$row->setCreated($created);
		return $row;

	}//end newAuditRow()
}//end class
