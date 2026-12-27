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
use Throwable;

/**
 * Single point of truth for the file-scoped manual-entity write path.
 *
 * Public surface is one method: `addManualEntity`. Tests cover happy /
 * reuse / idempotent / zero-match / file-not-extracted / RBAC-denied
 * paths against this surface.
 *
 * The gate, the chunk search, the catalogue and relation writes and the
 * audit rows live in ManualEntityFileGuard, ManualEntityChunkSearch,
 * ManualEntityRelationWriter and ManualEntityAuditWriter; this class runs
 * them in order and owns the transaction.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityService {
	/**
	 * The write-access gate.
	 *
	 * @var ManualEntityFileGuard
	 */
	private readonly ManualEntityFileGuard $guard;

	/**
	 * The chunk search.
	 *
	 * @var ManualEntityChunkSearch
	 */
	private readonly ManualEntityChunkSearch $search;

	/**
	 * The catalogue and relation writes.
	 *
	 * @var ManualEntityRelationWriter
	 */
	private readonly ManualEntityRelationWriter $relations;

	/**
	 * The audit rows.
	 *
	 * @var ManualEntityAuditWriter
	 */
	private readonly ManualEntityAuditWriter $audit;

	/**
	 * Constructor.
	 *
	 * @param ManualEntityCatalogue $catalogue The entity catalogue, relation and chunk mappers and the chunk text matcher
	 * @param ManualEntityRecording $recording The audit trail mapper, the root folder and the database connection
	 * @param ManualEntityContext   $context   The log sink, and the organisation and capacity a new entity is stamped with
	 */
	public function __construct(
		ManualEntityCatalogue $catalogue,
		private readonly ManualEntityRecording $recording,
		private readonly ManualEntityContext $context,
	) {
		$this->guard     = new ManualEntityFileGuard(recording: $recording, context: $context);
		$this->search    = new ManualEntityChunkSearch(catalogue: $catalogue, context: $context);
		$this->relations = new ManualEntityRelationWriter(catalogue: $catalogue, context: $context);
		$this->audit     = new ManualEntityAuditWriter(recording: $recording);
	}//end __construct()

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
		$this->guard->assertWritable(request: $request);

		// Run the matcher BEFORE opening the transaction: a regex compile
		// failure aborts the operation without any DB writes to roll back.
		[$matches, $organisation] = $this->search->search(request: $request);

		return $this->persistMatches(request: $request, matches: $matches, organisation: $organisation);
	}//end addManualEntity()

	/**
	 * Write the entity, its relations and the audit rows in one transaction.
	 *
	 * @param ManualEntityRequest        $request      The request.
	 * @param list<array<string, mixed>> $matches      The occurrences found.
	 * @param string|null                $organisation The organisation the entity belongs to.
	 *
	 * @return ManualEntityResult What was written.
	 *
	 * @throws ManualEntityException `internal_error` when a write fails; everything is rolled back.
	 */
	private function persistMatches(ManualEntityRequest $request, array $matches, ?string $organisation): ManualEntityResult {
		$this->recording->db->beginTransaction();
		try {
			$result = $this->relations->write(request: $request, matches: $matches, organisation: $organisation);
			$this->audit->write(request: $request, result: $result);
			$this->recording->db->commit();
		} catch (Throwable $error) {
			$this->recording->db->rollBack();
			if ($error instanceof ManualEntityException) {
				throw $error;
			}

			throw $this->transactionFailure(request: $request, error: $error);
		}//end try

		return $result;
	}//end persistMatches()

	/**
	 * Log and build the refusal for a failed write.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param Throwable           $error   What the write threw.
	 *
	 * @return ManualEntityException An `internal_error`.
	 */
	private function transactionFailure(ManualEntityRequest $request, Throwable $error): ManualEntityException {
		$this->context->logger->error(
			'[ManualEntityService] Transactional manual-entity write failed; rolled back',
			['file' => __FILE__, 'line' => __LINE__] + $this->guard->actorFields(request: $request) + [
				'errorClass' => $error::class,
				'errorCode' => $error->getCode(),
				'errorLocation' => $error->getFile().':'.$error->getLine(),
			]
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_INTERNAL_ERROR,
			message: 'Transactional manual-entity write failed: '.$error->getMessage(),
			previous: $error
		);
	}//end transactionFailure()
}//end class
