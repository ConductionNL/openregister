<?php

/**
 * OpenRegister ManualEntityAuditRows.
 *
 * Writes the audit-trail rows of one manual-entity call: `entity_create` when a
 * new catalogue row was inserted, and `entity_relations_batch_create` always.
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

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The audit rows a manual-entity call leaves, split from ManualEntityService.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityAuditRows {

	/**
	 * Constructor.
	 *
	 * @param AuditRowInsertInterface $auditTrailMapper Inserts the audit rows.
	 */
	public function __construct(
		private readonly AuditRowInsertInterface $auditTrailMapper,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function write(ManualEntityRequest $request, ManualEntityResult $result): void {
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

	}//end write()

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
