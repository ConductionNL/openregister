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
	 * @param ObjectEntity $record    The record the change waits beside.
	 * @param string       $submitter The submitting user.
	 * @param string       $chainKey  The approval chain that holds it.
	 * @param string       $draftKey  The key of the pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function held(ObjectEntity $record, string $submitter, string $chainKey, string $draftKey): void {
		$this->write(
			record: $record,
			action: 'held',
			marks: ['submittedBy' => $submitter, 'chain' => $chainKey, 'pendingChange' => $draftKey]
		);
	}//end held()

	/**
	 * Record that a held change was rejected, with the reviewer's reason.
	 *
	 * @param ObjectEntity $record   The record the change waited beside.
	 * @param string|null  $reviewer The rejecting user, when known.
	 * @param string|null  $reason   The rejection comment, when given.
	 * @param string       $chainKey The approval chain that held it.
	 * @param string       $draftKey The key of the pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function rejected(ObjectEntity $record, ?string $reviewer, ?string $reason, string $chainKey, string $draftKey): void {
		$this->write(
			record: $record,
			action: 'rejected',
			marks: ['rejectedBy' => $reviewer, 'reason' => $reason, 'chain' => $chainKey, 'pendingChange' => $draftKey]
		);
	}//end rejected()

	/**
	 * Write one entry; an entry that cannot be written never fails the gate it describes.
	 *
	 * @param ObjectEntity         $record The record.
	 * @param string               $action The audit action.
	 * @param array<string, mixed> $marks  The facts the entry carries.
	 *
	 * @return void
	 */
	private function write(ObjectEntity $record, string $action, array $marks): void {
		try {
			$this->auditTrails->recordChange(
				change: new AuditedChange(old: null, new: $record, action: $action, details: new AuditedChangeDetails(marks: $marks))
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ChangeGateListener] the {action} entry of {object} could not be written to the audit trail: {error}',
				context: ['action' => $action, 'object' => (string)$record->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end write()
}//end class
