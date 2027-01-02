<?php

/**
 * HandoffAuditWriter — the audit rows of an executed or dequeued handoff.
 *
 * Writes `handoff.executed` on the source and the target of a completed run and
 * `handoff.dequeued` on the source of a drained queue entry; a failed dequeue audit is logged,
 * never thrown.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Service\AppPrincipalContext;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;

/**
 * Writes the handoff audit rows.
 */
final class HandoffAuditWriter {
	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects   The handoff object access (object and schema mappers).
	 * @param HandoffProviders    $providers The handoff providers (semantic type resolver).
	 * @param HandoffLedger       $ledger    The handoff ledger (audit trail mapper, logger).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffProviders $providers,
		private readonly HandoffLedger $ledger,
	) {
	}//end __construct()

	/**
	 * One immutable audit row per side (actor, kind, handoff id,
	 * correlationId, resolved schema, deferred flag).
	 *
	 * @param HandoffRun $run The plan (source, kind, handoff id, correlation id, deferred flag) and
	 *                        the created target object; its schema is the resolved provider.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Successful request-to-case handoff)
	 */
	public function writeAuditRows(HandoffRun $run): void {
		$target = $run->target->object;
		$source = $run->plan->source;
		$context = $this->executedAuditContext(run: $run);

		$this->auditExecuted(
			object: $source,
			context: array_merge($context, ['direction' => 'handed-off-to', 'counterpart' => (string)$target->getUuid()])
		);
		$this->auditExecuted(
			object: $target,
			context: array_merge($context, ['direction' => 'originated-from', 'counterpart' => (string)$source->getUuid()])
		);

	}//end writeAuditRows()

	/**
	 * Record one `executed` audit row on an object.
	 *
	 * @param ObjectEntity         $object  The source or target object.
	 * @param array<string, mixed> $context The audit context.
	 *
	 * @return void
	 */
	private function auditExecuted(ObjectEntity $object, array $context): void {
		$this->ledger->auditTrailMapper->recordObjectEvent(
			event: new ObjectAuditEvent(object: $object, action: HandoffService::AUDIT_EXECUTED, context: $context)
		);
	}//end auditExecuted()

	/**
	 * The audit context shared by both `executed` rows of a handoff.
	 *
	 * @param HandoffRun $run The plan and the created target object.
	 *
	 * @return array<string, mixed> Handoff id, kind, correlation id, resolved schema, deferred flag,
	 *                              drain time and, for an app principal, the actor.
	 */
	private function executedAuditContext(HandoffRun $run): array {
		$request = $run->plan->request;
		$schema = $run->target->schema;
		$context = [
			'handoffId' => $request->handoffId,
			'targetKind' => $run->plan->kindUri(),
			'correlationId' => $request->correlationId,
			'resolvedSchema' => ($schema->getSlug() ?? (string)$schema->getId()),
			'deferred' => $request->deferred,
			'drainedAt' => null,
		];

		return array_merge($context, $this->requestAuditContext(request: $request));
	}//end executedAuditContext()

	/**
	 * The request-dependent part of the `executed` audit context.
	 *
	 * @param HandoffRequest $request The request.
	 *
	 * @return array<string, string> The drain time of a deferred run and the actor of an app principal.
	 */
	private function requestAuditContext(HandoffRequest $request): array {
		$context = [];
		if ($request->deferred === true) {
			$context['drainedAt'] = (new DateTime())->format('c');
		}
		if ($request->appId !== null) {
			$context['actor'] = AppPrincipalContext::PREFIX . $request->appId;
		}

		return $context;
	}//end requestAuditContext()

	/**
	 * Audit the successful drain of a parked entry on the source object.
	 *
	 * @param HandoffQueueEntry $entry The drained entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function auditDequeued(HandoffQueueEntry $entry): void {
		try {
			// Explicit register/schema context keeps MagicMapper on the one
			// correct magic table (no cross-table scan).
			$this->ledger->auditTrailMapper->recordObjectEvent(
				event: new ObjectAuditEvent(
					object: $this->entrySource(entry: $entry),
					action: HandoffService::AUDIT_DEQUEUED,
					context: $this->dequeuedAuditContext(entry: $entry)
				)
			);
		} catch (\Throwable $e) {
			$this->logDequeueAuditFailure(entry: $entry, error: $e);
		}//end try

	}//end auditDequeued()

	/**
	 * Log that the dequeue audit row could not be written.
	 *
	 * @param HandoffQueueEntry $entry The dequeued entry.
	 * @param \Throwable        $error What the audit write threw.
	 *
	 * @return void
	 */
	private function logDequeueAuditFailure(HandoffQueueEntry $entry, \Throwable $error): void {
		$this->ledger->logger->warning(
			message: '[HandoffService] Could not write dequeue audit row',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entry' => $entry->getId(), 'error' => $error->getMessage()]
		);
	}//end logDequeueAuditFailure()

	/**
	 * The audit context of a drained entry.
	 *
	 * @param HandoffQueueEntry $entry The drained entry.
	 *
	 * @return array<string, mixed> Handoff id, kind, correlation id, deferred flag, park and drain times.
	 */
	private function dequeuedAuditContext(HandoffQueueEntry $entry): array {
		return [
			'handoffId' => $entry->getHandoffId(),
			'targetKind' => $entry->getTargetKind(),
			'correlationId' => $entry->getCorrelationId(),
			'deferred' => true,
			'parkedAt' => $entry->getCreated()->format('c'),
			'drainedAt' => ($entry->getExecutedAt()?->format('c') ?? (new DateTime())->format('c')),
		];
	}//end dequeuedAuditContext()

	/**
	 * The raw source row of a queue entry, read in its own register/schema context.
	 *
	 * @param HandoffQueueEntry $entry The queue entry.
	 *
	 * @return ObjectEntity The source object (no RBAC, no multitenancy filter).
	 */
	private function entrySource(HandoffQueueEntry $entry): ObjectEntity {
		// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
		$sourceSchema = $this->objects->schemaMapper->find(id: (string)$entry->getSourceSchema(), _rbac: false);
		$sourceRegister = $this->providers->semanticTypeResolver->findRegisterForSchema(schema: $sourceSchema);

		return $this->objects->objectMapper->find(
			identifier: $entry->getSourceObjectUuid(),
			register: $sourceRegister,
			schema: $sourceSchema,
			_rbac: false,
			_multitenancy: false
		);
	}//end entrySource()
}//end class
