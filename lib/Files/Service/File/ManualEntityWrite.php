<?php

/**
 * OpenRegister ManualEntityWrite.
 *
 * Writes a manual entity, its relations and its audit rows in one transaction.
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

use OCA\OpenRegister\Exception\ChunkMatcherException;

use OCA\OpenRegister\Exception\ManualEntityException;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The transactional write of the manual-entity flow: all rows are written, or none.
 */
final class ManualEntityWrite {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db        The connection for explicit transaction control.
	 * @param LoggerInterface            $logger    The log sink for rolled-back writes.
	 * @param ManualEntityCatalogueEntry $entries   The catalogue entry lookup.
	 * @param ManualEntityRelationRows   $relations The relation row writer.
	 * @param ManualEntityAuditLog       $auditLog  The audit-trail writer.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ManualEntityCatalogueEntry $entries,
		private readonly ManualEntityRelationRows $relations,
		private readonly ManualEntityAuditLog $auditLog,
	) {
	}//end __construct()

	/**
	 * Write the entity, its relations and the audit rows, rolling back on any failure.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param FileChunkMatches    $found   The matches in the file and their organisation.
	 *
	 * @return ManualEntityResult The entity and relations written.
	 *
	 * @throws ManualEntityException When the write fails; it is rolled back.
	 */
	public function write(ManualEntityRequest $request, FileChunkMatches $found): ManualEntityResult {
		$this->db->beginTransaction();
		try {
			$result = $this->writeEntityAndRelations(request: $request, found: $found);
			$this->auditLog->record(request: $request, result: $result);

			$this->db->commit();
		} catch (Throwable $error) {
			$this->db->rollBack();
			if ($error instanceof ManualEntityException) {
				throw $error;
			}

			throw $this->transactionFailure(request: $request, error: $error);
		}//end try

		return $result;
	}//end write()

	/**
	 * Find or create the entity and insert its relation rows.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param FileChunkMatches    $found   The matches in the file and their organisation.
	 *
	 * @return ManualEntityResult The entity and relations written.
	 */
	private function writeEntityAndRelations(ManualEntityRequest $request, FileChunkMatches $found): ManualEntityResult {
		[$entity, $entityWasNew] = $this->entries->lookupOrCreate(request: $request, organisation: $found->organisation);
		$placement = new EntityPlacement(fileId: $request->fileId, entity: $entity);
		[$insertedRelations, $matchesSkipped] = $this->relations->insertForMatches(placement: $placement, matches: $found->matches);

		return new ManualEntityResult(
			entity: $entity,
			entityWasNew: $entityWasNew,
			relations: $insertedRelations,
			matchesSkipped: $matchesSkipped
		);
	}//end writeEntityAndRelations()

	/**
	 * Log a rolled-back write and wrap its error.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param Throwable           $error   The error that aborted the write.
	 *
	 * @return ManualEntityException The internal-error exception.
	 */
	private function transactionFailure(ManualEntityRequest $request, Throwable $error): ManualEntityException {
		$this->logger->error(
			'[ManualEntityService] Transactional manual-entity write failed; rolled back',
			[
				'file' => __FILE__,
				'line' => __LINE__,
				'fileId' => $request->fileId,
				'actor' => $request->actor->getUID(),
				'errorClass' => $error::class,
				'errorCode' => $error->getCode(),
				'errorLocation' => $error->getFile() . ':' . $error->getLine(),
			]
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_INTERNAL_ERROR,
			message: 'Transactional manual-entity write failed: ' . $error->getMessage(),
			previous: $error
		);
	}//end transactionFailure()
}//end class
