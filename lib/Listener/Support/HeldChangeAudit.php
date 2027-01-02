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
use OCA\OpenRegister\Db\ObjectEntity;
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
	 * Record that a change was submitted and is held for approval.
	 *
	 * @param ObjectEntity $record The record the change waits beside.
	 * @param HeldChangeFacts $facts The submitter, the chain and the pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function held(ObjectEntity $record, HeldChangeFacts $facts): void {
		$this->write(change: $this->change(record: $record, action: 'held', facts: $facts));
	}//end held()

	/**
	 * Record that a held change was rejected, with the reviewer's reason.
	 *
	 * @param ObjectEntity $record The record the change waited beside.
	 * @param HeldChangeFacts $facts The reviewer, the reason, the chain and the pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function rejected(ObjectEntity $record, HeldChangeFacts $facts): void {
		$this->write(change: $this->change(record: $record, action: 'rejected', facts: $facts));
	}//end rejected()

	/**
	 * The audited change of one action on a record.
	 *
	 * @param ObjectEntity    $record The record.
	 * @param string          $action The audit action.
	 * @param HeldChangeFacts $facts  The facts the entry carries.
	 *
	 * @return AuditedChange
	 */
	private function change(ObjectEntity $record, string $action, HeldChangeFacts $facts): AuditedChange {
		return new AuditedChange(old: null, new: $record, action: $action, details: new AuditedChangeDetails(marks: $facts->marks(action: $action)));
	}//end change()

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
