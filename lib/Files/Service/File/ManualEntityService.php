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

/**
 * Single point of truth for the file-scoped manual-entity write path.
 *
 * Public surface is one method: `addManualEntity`. Tests cover happy /
 * reuse / idempotent / zero-match / file-not-extracted / RBAC-denied
 * paths against this surface.
 */
class ManualEntityService {
	/**
	 * The check that the acting user may write the target file.
	 *
	 * @var ManualEntityFileAccess
	 */
	private readonly ManualEntityFileAccess $fileAccess;

	/**
	 * The search for the value in the file's chunks.
	 *
	 * @var ManualEntityChunkFinder
	 */
	private readonly ManualEntityChunkFinder $chunkFinder;

	/**
	 * The transactional write of entity, relations and audit rows.
	 *
	 * @var ManualEntityWrite
	 */
	private readonly ManualEntityWrite $writer;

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
		$this->fileAccess  = new ManualEntityFileAccess(recording: $recording, logger: $context->logger);
		$this->chunkFinder = new ManualEntityChunkFinder(
			chunkMapper: $catalogue->chunkMapper,
			matcher: $catalogue->matcher,
			entityOrganisation: $context->entityOrganisation
		);
		$this->writer      = new ManualEntityWrite(
			db: $recording->db,
			logger: $context->logger,
			entries: new ManualEntityCatalogueEntry(gdprEntityMapper: $catalogue->gdprEntityMapper),
			relations: new ManualEntityRelationRows(
				entityRelationMapper: $catalogue->entityRelationMapper,
				personCapacity: $context->personCapacity
			),
			auditLog: new ManualEntityAuditLog(auditTrailMapper: $recording->auditTrailMapper)
		);
	}//end __construct()

	/**
	 * Mark a value as an entity in a file: find or create it, link every occurrence and audit the write.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return ManualEntityResult The entity and relations written.
	 *
	 * @throws \OCA\OpenRegister\Exception\ManualEntityException On access denial, missing chunks, a match failure or a failed write.
	 */
	public function addManualEntity(ManualEntityRequest $request): ManualEntityResult {
		$this->fileAccess->assertWritable(request: $request);

		// Run the matcher BEFORE opening the transaction: a regex compile
		// failure aborts the operation without any DB writes to roll back.
		return $this->writer->write(request: $request, found: $this->chunkFinder->find(request: $request));
	}//end addManualEntity()
}//end class
