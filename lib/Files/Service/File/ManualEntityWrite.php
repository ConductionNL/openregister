<?php

/**
 * OpenRegister ManualEntityWrite.
 *
 * Writes the catalogue entry, the relation rows and the audit rows of one
 * manual-entity call in a single transaction, and rolls it back on failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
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
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The transactional write of a manual-entity call, split from ManualEntityService.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityWrite {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db             Connection for explicit transaction control.
	 * @param LoggerInterface            $logger         Structured log sink for forensic context on rollback paths.
	 * @param ManualEntityCatalogueEntry $catalogueEntry Finds or creates the catalogue entry a call marks.
	 * @param ManualEntityRelationRows   $relationRows   Writes a relation row per new match position.
	 * @param ManualEntityAuditRows      $auditRows      Writes the audit-trail rows of a call.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ManualEntityCatalogueEntry $catalogueEntry,
		private readonly ManualEntityRelationRows $relationRows,
		private readonly ManualEntityAuditRows $auditRows,
	) {
	}//end __construct()

	/**
	 * Write the catalogue entry, the relation rows and the audit rows in one transaction.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param FileChunkMatches    $found   The matcher output and the organisation of the file's chunks.
	 *
	 * @return ManualEntityResult The persisted entity, relation rows and match counts.
	 *
	 * @throws ManualEntityException When any write fails; the transaction is rolled back.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function persistMatches(ManualEntityRequest $request, FileChunkMatches $found): ManualEntityResult {
		$this->db->beginTransaction();
		try {
			$result = $this->writeEntityAndRelations(request: $request, found: $found);
			$this->auditRows->write(request: $request, result: $result);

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
		[$entity, $entityWasNew] = $this->catalogueEntry->lookupOrCreate(request: $request, organisation: $found->organisation);
		$placement = new EntityPlacement(fileId: $request->fileId, entity: $entity);
		[$insertedRelations, $matchesSkipped] = $this->relationRows->insertForMatches(placement: $placement, matches: $found->matches);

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
}//end class
