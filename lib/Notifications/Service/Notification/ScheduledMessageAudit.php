<?php

/**
 * Write what the sweep did with a scheduled message on its bound object's audit trail.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectActivityAuditInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The sending and failing entries of a scheduled message, on the object it is
 * bound to. Scheduling and cancelling are written by ScheduledMessageScheduler,
 * which has the object in hand; the sweep runs without a user and knows only
 * the object's uuid, so the object is read here in the system context.
 *
 * An entry is a record of what happened, never a condition for it: a message
 * that was sent stays sent when its entry cannot be written, and the failure
 * is logged instead.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */
class ScheduledMessageAudit {

	/**
	 * The audit action of a scheduled message that was sent.
	 */
	public const AUDIT_SENT = 'message.sent';

	/**
	 * The audit action of a scheduled message whose send failed.
	 */
	public const AUDIT_FAILED = 'message.failed';

	/**
	 * Constructor.
	 *
	 * @param ObjectActivityAuditInterface $activity Reads the bound object without a user and writes on its audit trail.
	 * @param LoggerInterface              $logger   Logs an entry that could not be written.
	 */
	public function __construct(
		private readonly ObjectActivityAuditInterface $activity,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record that a scheduled message was sent.
	 *
	 * @param array<string,mixed> $message The stored message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function sent(array $message): void {
		$this->record(
			message: $message,
			entry: ['action' => self::AUDIT_SENT, 'context' => ['messageId' => (string)($message['messageId'] ?? '')]]
		);
	}//end sent()

	/**
	 * Record that a scheduled message's send failed: with the cause, the
	 * attempt it was, and whether it is parked (no further attempt) or will be
	 * tried again.
	 *
	 * @param array<string,mixed> $message The stored message, as claimed.
	 * @param array<string,mixed> $outcome What was written after the failure: its state and last error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function failed(array $message, array $outcome): void {
		$this->record(
			message: $message,
			entry: [
				'action' => self::AUDIT_FAILED,
				'context' => [
					'error' => (string)($outcome['lastError'] ?? ''),
					'attempt' => (int)($message['attempts'] ?? 0),
					'parked' => (($outcome['state'] ?? null) === ScheduledMessagePolicy::PARKED),
				],
			]
		);
	}//end failed()

	/**
	 * Write one entry on the bound object; nothing for an unbound message.
	 *
	 * @param array<string,mixed>                                    $message The stored message.
	 * @param array{action: string, context: array<string,mixed>} $entry   The audit action and what the entry says beside the message.
	 *
	 * @return void
	 */
	private function record(array $message, array $entry): void {
		$objectUuid = (string)($message['objectUuid'] ?? '');
		if ($objectUuid === '') {
			return;
		}

		$context = self::entryContext(message: $message, context: $entry['context']);
		try {
			$this->activity->record(objectUuid: $objectUuid, action: $entry['action'], context: $context);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ScheduledMessageAudit] audit entry failed',
				['action' => $entry['action'], 'message' => (string)($message['id'] ?? ''), 'error' => $e->getMessage()]
			);
		}
	}//end record()

	/**
	 * What an entry says: the message's id and channel, then the rest of the context.
	 *
	 * @param array<string,mixed> $message The stored message.
	 * @param array<string,mixed> $context What the entry says beside the message.
	 *
	 * @return array<string,mixed> The entry's context.
	 */
	private static function entryContext(array $message, array $context): array {
		return ['message' => (string)($message['id'] ?? ''), 'channel' => (string)($message['channel'] ?? '')] + $context;
	}//end entryContext()
}//end class
