<?php

/**
 * Write the scheduling and the cancellation of a message on the bound object's audit trail.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the scheduling and the cancellation of a message on the bound object's audit trail
 * (the sweep's sent and failed entries are ScheduledMessageAudit's).
 *
 * A failed audit write is logged and never fails the scheduling call.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */
final class ScheduledMessageAuditWriter {
	/**
	 * Constructor.
	 *
	 * @param ObjectAuditRecorderInterface $auditTrail Writes on the bound object's audit trail.
	 * @param LoggerInterface              $logger     Logs an audit failure, which never fails the call.
	 */
	public function __construct(
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write an entry on the bound object's audit trail; nothing for an unbound message.
	 *
	 * @param ObjectEntity|null                                    $object The object.
	 * @param array{action: string, context: array<string, mixed>} $entry  The audit action and what the entry says.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function record(?ObjectEntity $object, array $entry): void {
		if ($object === null) {
			return;
		}

		try {
			$this->auditTrail->writeObjectEvent(entry: new ObjectAuditEntry(object: $object, action: $entry['action'], context: $entry['context']));
		} catch (Throwable $e) {
			$this->logger->warning('[ScheduledMessageScheduler] audit entry failed', ['action' => $entry['action'], 'error' => $e->getMessage()]);
		}
	}//end record()
}//end class
