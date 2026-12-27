<?php

/**
 * The audit rows of the manual-entity flow.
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

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Writes an `entity_create` row for a new catalogue entry and an
 * `entity_relations_batch_create` row for every call.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityAuditWriter {
	/**
	 * Writes the audit rows; only the insert port is needed.
	 *
	 * @var AuditRowInsertInterface
	 */
	private readonly AuditRowInsertInterface $auditTrailMapper;

	/**
	 * Constructor.
	 *
	 * @param ManualEntityRecording $recording The audit-row writer.
	 */
	public function __construct(ManualEntityRecording $recording) {
		$this->auditTrailMapper = $recording->auditTrailMapper;
	}//end __construct()

	/**
	 * Write the audit rows for one call.
	 *
	 * @param ManualEntityRequest $request The actor, value, type and file.
	 * @param ManualEntityResult  $result  What was written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function write(ManualEntityRequest $request, ManualEntityResult $result): void {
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
	}//end write()

	/**
	 * The change of an `entity_create` row.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param ManualEntityResult  $result  The result.
	 *
	 * @return array<string, mixed> The change.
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
	 * The change of an `entity_relations_batch_create` row.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param ManualEntityResult  $result  The result.
	 *
	 * @return array<string, mixed> The change.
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
				'relationIds' => $result->relationIds(),
			],
		];
	}//end batchCreateChange()

	/**
	 * A new audit row for the actor at the moment.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param DateTime            $created The moment.
	 *
	 * @return AuditTrail The row, without action and change.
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
