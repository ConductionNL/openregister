<?php

/**
 * HandoffParking — parking a queue-mode handoff whose kind has no provider.
 *
 * In hide mode it refuses with provider-unavailable; in queue mode it inserts a durable
 * queue entry for the current user and audits the parking on the source object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Exception\HandoffException;
use Symfony\Component\Uid\Uuid;

/**
 * The degradation of a handoff without a provider.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Scenario: No provider installed, hide mode)
 */
final class HandoffParking {
	/**
	 * Constructor.
	 *
	 * @param HandoffLedger $ledger The queue mapper and the audit trail mapper.
	 * @param HandoffRequesters $requesters The user session of the requester.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffLedger $ledger,
		private readonly HandoffRequesters $requesters,
	) {
	}//end __construct()

	/**
	 * Degrade when no provider implements the kind: `hide` → typed
	 * provider-unavailable error (409-class, never 5xx); `queue` → park a
	 * durable queue entry + audit + 202-style parked result.
	 *
	 * @param HandoffPlan $plan The plan whose kind has no provider.
	 *
	 * @return array<string, mixed> The parked result (queue mode only).
	 *
	 * @throws HandoffException In hide mode (provider unavailable).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, hide mode)
	 */
	public function park(HandoffPlan $plan): array {
		$this->assertMayQueue(plan: $plan);
		$queueEntry = $this->ledger->queueMapper->insert(entity: $this->newQueueEntry(plan: $plan));
		$this->auditQueued(plan: $plan, queueEntry: $queueEntry);

		return [
			'status' => 'parked',
			'correlationId' => $queueEntry->getCorrelationId(),
			'queueEntry' => $queueEntry->jsonSerialize(),
		];

	}//end park()

	/**
	 * Refuse with `provider-unavailable` unless the entry queues and no app asked.
	 *
	 * @param HandoffPlan $plan The handoff plan.
	 *
	 * @return void
	 *
	 * @throws HandoffException When the handoff may not be parked.
	 */
	private function assertMayQueue(HandoffPlan $plan): void {
		$mode = (string)($plan->entry['whenUnavailable'] ?? 'hide');
		if ($mode !== 'queue' || $plan->request->appId !== null) {
			throw new HandoffException(
				errorCode: HandoffException::PROVIDER_UNAVAILABLE,
				message: sprintf('No installed schema implements "%s"; the source object keeps working standalone.', $plan->kindUri())
			);
		}
	}//end assertMayQueue()

	/**
	 * A parked queue entry for a plan, requested by the current user under a fresh correlation id.
	 *
	 * @param HandoffPlan $plan The plan whose kind has no provider.
	 *
	 * @return HandoffQueueEntry The entry, not yet inserted.
	 */
	private function newQueueEntry(HandoffPlan $plan): HandoffQueueEntry {
		$source = $plan->source;

		$queueEntry = new HandoffQueueEntry();
		$queueEntry->setSourceObjectUuid((string)$source->getUuid());
		$queueEntry->setSourceRegister((int)$source->getRegister());
		$queueEntry->setSourceSchema((int)$source->getSchema());
		$queueEntry->setHandoffId($plan->request->handoffId);
		$queueEntry->setTargetKind($plan->kindUri());
		$queueEntry->setRequestingUser(($this->requesters->userSession->getUser()?->getUID() ?? ''));
		$queueEntry->setCorrelationId(Uuid::v4()->toRfc4122());
		$queueEntry->setMappingHash(hash('sha256', (string)json_encode($plan->entry['mapping'] ?? [])));
		$queueEntry->setStatus(HandoffQueueEntry::STATUS_PARKED);
		// Explicit setter (not just the constructor default) so QBMapper marks
		// the column as updated and includes it in the INSERT.
		$queueEntry->setCreated(new DateTime());

		return $queueEntry;
	}//end newQueueEntry()

	/**
	 * Audit the parking of a handoff on its source object.
	 *
	 * @param HandoffPlan       $plan       The plan whose kind has no provider.
	 * @param HandoffQueueEntry $queueEntry The inserted queue entry.
	 *
	 * @return void
	 */
	private function auditQueued(HandoffPlan $plan, HandoffQueueEntry $queueEntry): void {
		$this->ledger->auditTrailMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $plan->source,
				action: HandoffService::AUDIT_QUEUED,
				context: [
					'handoffId' => $plan->request->handoffId,
					'targetKind' => $plan->kindUri(),
					'correlationId' => $queueEntry->getCorrelationId(),
					'deferred' => true,
					'parkedAt' => $queueEntry->getCreated()->format('c'),
				]
			)
		);
	}//end auditQueued()
}//end class
