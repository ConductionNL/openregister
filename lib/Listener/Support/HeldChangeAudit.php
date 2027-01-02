<?php

/**
 * OpenRegister held change audit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Task;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records a change an approval chain holds, and its rejection, on the record's own audit trail.
 *
 * A held create is never stored, so without these entries the trail would show
 * neither who submitted it nor why it was turned down.
 *
 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
 */
final class HeldChangeAudit {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrails The audit trail writer.
	 * @param LoggerInterface           $logger      Logs an entry that could not be written.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrails,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A stub of a record that carries only its identity, so an entry never lists the record's fields as changed.
	 *
	 * @param ObjectEntity $record The record.
	 *
	 * @return ObjectEntity The stub.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public static function ofRecord(ObjectEntity $record): ObjectEntity {
		$stub = new ObjectEntity();
		$stub->setUuid((string)$record->getUuid());
		$stub->setRegister($record->getRegister());
		$stub->setSchema($record->getSchema());
		$stub->setObject([]);

		return $stub;
	}//end ofRecord()

	/**
	 * A stub of the record a pending change waits beside, named by its uuid and the pending change's register and schema.
	 *
	 * @param string       $uuid  The record uuid.
	 * @param DraftVersion $draft The pending change.
	 *
	 * @return ObjectEntity The stub.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public static function ofDraft(string $uuid, DraftVersion $draft): ObjectEntity {
		$stub = new ObjectEntity();
		$stub->setUuid($uuid);
		$stub->setRegister((string)$draft->getObjectRegister());
		$stub->setSchema((string)$draft->getObjectSchema());
		$stub->setObject([]);

		return $stub;
	}//end ofDraft()

	/**
	 * Record that a change was submitted and is held for approval.
	 *
	 * @param ObjectEntity    $record The record the change waits beside.
	 * @param HeldChangeFacts $facts  The chain, the pending change and the submitter.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function held(ObjectEntity $record, HeldChangeFacts $facts): void {
		$this->write(
			change: new AuditedChange(
				old: null,
				new: self::ofRecord(record: $record),
				action: 'held',
				details: new AuditedChangeDetails(marks: $facts->marks(action: 'held'))
			)
		);
	}//end held()

	/**
	 * Record that a held change was rejected, with the reviewer's reason.
	 *
	 * @param ObjectEntity    $record The record the change waited beside.
	 * @param HeldChangeFacts $facts  The chain, the pending change, the reviewer and the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function rejected(ObjectEntity $record, HeldChangeFacts $facts): void {
		$this->write(
			change: new AuditedChange(
				old: null,
				new: self::ofRecord(record: $record),
				action: 'rejected',
				details: new AuditedChangeDetails(marks: $facts->marks(action: 'rejected'))
			)
		);
	}//end rejected()

	/**
	 * Record the rejection of a pending change, read from the change itself and the task that rejected it.
	 *
	 * @param DraftVersion $draft The rejected pending change.
	 * @param Task         $task  The task that rejected it, with the reviewer and the comment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function rejectedChange(DraftVersion $draft, Task $task): void {
		$facts = (new HeldChangeFacts(chainKey: (string)$draft->getName(), draftKey: (string)$draft->getDraftKey()))
			->by(actor: $task->getCompletedBy())
			->because(reason: $task->getComment());

		$this->rejected(record: self::ofDraft(uuid: (string)$draft->getObjectUuid(), draft: $draft), facts: $facts);
	}//end rejectedChange()

	/**
	 * Write one entry; an entry that cannot be written never fails the gate it describes.
	 *
	 * @param AuditedChange $change The change to record.
	 *
	 * @return void
	 */
	private function write(AuditedChange $change): void {
		try {
			$this->auditTrails->recordChange(change: $change);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ChangeGateListener] the {action} entry of {object} could not be written to the audit trail: {error}',
				context: ['action' => (string)$change->action, 'object' => (string)$change->new?->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end write()
}//end class
