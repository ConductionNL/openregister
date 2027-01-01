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

use OCA\OpenRegister\Exception\ManualEntityException;

/**
 * Single point of truth for the file-scoped manual-entity write path.
 *
 * Public surface is one method: `addManualEntity`. Tests cover happy /
 * reuse / idempotent / zero-match / file-not-extracted / RBAC-denied
 * paths against this surface.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityService {
	/**
	 * Finds the matches of a call in the file's extracted chunks.
	 *
	 * @var ManualEntityChunkMatches
	 */
	private readonly ManualEntityChunkMatches $chunkMatches;

	/**
	 * Writes the entity, relation and audit rows of a call in one transaction.
	 *
	 * @var ManualEntityWrite
	 */
	private readonly ManualEntityWrite $write;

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
		$this->chunkMatches = self::chunkMatchesFrom(catalogue: $catalogue, context: $context);
		$this->write = new ManualEntityWrite(
			db: $recording->db,
			logger: $context->logger,
			catalogueEntry: new ManualEntityCatalogueEntry(gdprEntityMapper: $catalogue->gdprEntityMapper),
			relationRows: new ManualEntityRelationRows(entityRelationMapper: $catalogue->entityRelationMapper, personCapacity: $context->personCapacity),
			auditRows: new ManualEntityAuditRows(auditTrailMapper: $recording->auditTrailMapper),
		);
		$this->fileAccess = new ManualEntityFileAccess(recording: $recording, logger: $context->logger);
	}//end __construct()

	/**
	 * The matcher that finds a manual entity's text in a file's chunks.
	 *
	 * @param ManualEntityCatalogue $catalogue The chunk mapper and the chunk text matcher
	 * @param ManualEntityContext   $context   The organisation a new entity is stamped with
	 *
	 * @return ManualEntityChunkMatches The chunk matcher
	 */
	private static function chunkMatchesFrom(ManualEntityCatalogue $catalogue, ManualEntityContext $context): ManualEntityChunkMatches
	{
		return new ManualEntityChunkMatches(
			chunkMapper: $catalogue->chunkMapper,
			matcher: $catalogue->matcher,
			entityOrganisation: $context->entityOrganisation
		);
	}//end chunkMatchesFrom()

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
		return $this->write->persistMatches(request: $request, found: $this->chunkMatches->match(request: $request));

	}//end addManualEntity()

}//end class
