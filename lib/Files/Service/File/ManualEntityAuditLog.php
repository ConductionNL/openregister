<?php

/**
 * OpenRegister ManualEntityAuditLog.
 *
 * Writes the audit-trail rows of a manual-entity write.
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

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The audit trail of a manual-entity write: the entity's creation, when new, and the relation batch.
 */
final class ManualEntityAuditLog {
	/**
	 * Constructor.
	 *
	 * @param AuditRowInsertInterface $auditTrailMapper The audit-trail persistence.
	 */
	public function __construct(
		private readonly AuditRowInsertInterface $auditTrailMapper,
	) {
	}//end __construct()

	/**
	 * Write the audit rows for a manual-entity result.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult  $result  The entity and relations written.
	 *
	 * @return void
	 */
	public function record(ManualEntityRequest $request, ManualEntityResult $result): void {
		$now = new DateTime();

		if ($result->entityWasNew === true) {
			// The audit row reads the category from the entity, so the
			// server-derived value is recorded verbatim.
			$entityAudit = self::newAuditRow(request: $request, created: $now);
			$entityAudit->setAction('entity_create');
			$entityAudit->setChanged(self::entityCreateChange(request: $request, result: $result));
			$this->auditTrailMapper->insert($entityAudit);
		}

		$batchAudit = self::newAuditRow(request: $request, created: $now);
		$batchAudit->setAction('entity_relations_batch_create');
		$batchAudit->setChanged(self::batchCreateChange(request: $request, result: $result));
		$this->auditTrailMapper->insert($batchAudit);
	}//end record()

	/**
	 * The change of the entity-create audit row.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult  $result  The entity and relations written.
	 *
	 * @return array The change.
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
	 * The change of the relation-batch audit row.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param ManualEntityResult  $result  The entity and relations written.
	 *
	 * @return array The change.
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
				'relationIds' => array_map(
					static fn (EntityRelation $r): int => (int)$r->getId(),
					$result->relations
				),
			],
		];
	}//end batchCreateChange()

	/**
	 * A new audit row stamped with the actor and time.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param DateTime            $created The time of the write.
	 *
	 * @return AuditTrail The row.
	 */
	private static function newAuditRow(ManualEntityRequest $request, DateTime $created): AuditTrail {
		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		$row->setUser($request->actor->getUID());
		$row->setUserName(null);
		$row->setCreated($created);
		return $row;
	}//end newAuditRow()
}//end class
