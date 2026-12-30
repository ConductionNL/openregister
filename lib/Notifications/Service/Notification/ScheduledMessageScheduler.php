<?php

/**
 * Schedule a composed message, list an object's messages and cancel one.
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessagesInterface;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The scheduling side of the send leaf: a send with `sendAt` is stored as
 * pending for the sweep, bound to an object when one is given, and every
 * scheduling and cancellation is written on that object's audit trail.
 *
 * Only the author, or a user with `update` on the bound object, cancels; a
 * message that already left, was parked or was cancelled cannot be cancelled.
 * The cancel is a compare-and-set on state and attempts, so it cannot cross a
 * sweep that claims the same row.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */
class ScheduledMessageScheduler implements ScheduledMessagesInterface {

	/**
	 * The audit action of a scheduling.
	 */
	public const AUDIT_SCHEDULED = 'message.scheduled';

	/**
	 * The audit action of a cancellation.
	 */
	public const AUDIT_CANCELLED = 'message.cancelled';

	/**
	 * Accepts only a send moment in the future.
	 *
	 * @var ScheduledMessagePolicy
	 */
	private readonly ScheduledMessagePolicy $policy;

	/**
	 * Constructor. The policy holds no state, so the scheduler builds it itself.
	 *
	 * @param ScheduledMessageStoreInterface $store      The scheduled messages.
	 * @param TimelineVisibilityServiceInterface      $visibility Answers whether the caller holds `update` on an object.
	 * @param ObjectAuditRecorderInterface   $auditTrail Writes on the bound object's audit trail.
	 * @param IUserSession                   $session    The caller.
	 * @param LoggerInterface                $logger     Logs an audit failure, which never fails the call.
	 */
	public function __construct(
		private readonly ScheduledMessageStoreInterface $store,
		private readonly TimelineVisibilityServiceInterface $visibility,
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
	) {
		$this->policy = new ScheduledMessagePolicy();
	}//end __construct()

	/**
	 * Store a send for later and answer the stored message.
	 *
	 * A sendAt that is not a date or not in the future is refused by
	 * ScheduledMessagePolicy::futureSendAt() with an InvalidArgumentException.
	 *
	 * @param array<string, mixed> $message channel, source, path, body, headers, sendAt (ISO 8601).
	 * @param ObjectEntity|null    $object  The object the message is bound to, if any.
	 * @param DateTimeImmutable    $now     The moment of the request.
	 *
	 * @return array<string, mixed> The stored message.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	#[\Override]
	public function schedule(array $message, ?ObjectEntity $object, DateTimeImmutable $now): array {
		$sendAt = $this->policy->futureSendAt(value: (string)($message['sendAt'] ?? ''), now: $now);
		$row = $this->rowFor(message: $message, object: $object);
		$row['sendAt'] = $sendAt->format(DATE_ATOM);
		$id = $this->store->insert(message: $row);
		$this->audit(
			object: $object,
			entry: ['action' => self::AUDIT_SCHEDULED, 'context' => ['message' => $id, 'channel' => $row['channel'], 'sendAt' => $row['sendAt']]]
		);

		return ['id' => $id, 'state' => ScheduledMessagePolicy::PENDING, 'sendAt' => $row['sendAt'], 'channel' => $row['channel']];
	}//end schedule()

	/**
	 * The row a scheduled message is stored as, before its send moment: what to send, on which object, by whom.
	 *
	 * @param array<string, mixed> $message The channel, source, path, body and headers.
	 * @param ObjectEntity|null    $object  The object it is bound to, if any.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function rowFor(array $message, ?ObjectEntity $object): array {
		return [
			'channel' => (string)($message['channel'] ?? ''),
			'source' => (string)($message['source'] ?? ''),
			'path' => (string)($message['path'] ?? ''),
			'body' => ($message['body'] ?? []),
			'headers' => ($message['headers'] ?? []),
			'objectUuid' => $object?->getUuid(),
			'author' => $this->callerUid(),
		];
	}//end rowFor()

	/**
	 * The messages bound to an object the caller may read.
	 *
	 * @param ObjectEntity $object The object, already resolved under the caller's read access.
	 * @param int          $limit  The most messages to return.
	 *
	 * @return array<int, array<string, mixed>> The messages, newest first, without their bodies.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function forObject(ObjectEntity $object, int $limit = 50): array {
		$listed = [];
		foreach ($this->store->forObject(objectUuid: (string)$object->getUuid(), limit: $limit) as $row) {
			$listed[] = self::listedRow(row: $row);
		}

		return $listed;
	}//end forObject()

	/**
	 * A stored message as the object's list shows it: its state and delivery, without its body.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private static function listedRow(array $row): array {
		return [
			'id' => $row['id'],
			'channel' => $row['channel'],
			'state' => $row['state'],
			'sendAt' => $row['sendAt'],
			'author' => $row['author'],
			'attempts' => $row['attempts'],
			'messageId' => $row['messageId'],
			'lastError' => $row['lastError'],
		];
	}//end listedRow()

	/**
	 * Cancel a pending or claimed message bound to the object.
	 *
	 * @param ObjectEntity $object The object, already resolved under the caller's read access.
	 * @param string       $id     The message.
	 *
	 * @return array<string, mixed> The message as it now reads.
	 *
	 * @throws ScheduledMessageRefusal When it is not on this object, the caller may not cancel it, or it can no longer be cancelled.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function cancel(ObjectEntity $object, string $id): array {
		$row = $this->cancellableRow(object: $object, id: $id);

		if ($this->markCancelled(row: $row) === false) {
			$state = $this->currentState(id: $id, fallback: (string)$row['state']);
			throw new ScheduledMessageRefusal(message: 'This message can no longer be cancelled: it reads '.$state, status: 409);
		}

		$this->audit(
			object: $object,
			entry: ['action' => self::AUDIT_CANCELLED, 'context' => ['message' => (string)$row['id'], 'channel' => ($row['channel'] ?? '')]]
		);

		return ['id' => (string)$row['id'], 'state' => ScheduledMessagePolicy::CANCELLED];
	}//end cancel()

	/**
	 * Move a pending or claimed message to cancelled, only when it still reads as the row says.
	 *
	 * @param array<string, mixed> $row The message as it was read.
	 *
	 * @return bool True when this call cancelled it.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function markCancelled(array $row): bool {
		$open = [ScheduledMessagePolicy::PENDING, ScheduledMessagePolicy::CLAIMED];
		if (in_array($row['state'], $open, true) === false) {
			return false;
		}

		return $this->store->compareAndSet(
			expect: ['id' => (string)$row['id'], 'state' => (string)$row['state'], 'attempts' => (int)$row['attempts']],
			set: ['state' => ScheduledMessagePolicy::CANCELLED]
		);
	}//end markCancelled()

	/**
	 * The message to cancel: it must be on this object, and the caller its author or someone who may update the object.
	 *
	 * @param ObjectEntity $object The object, already resolved under the caller's read access.
	 * @param string       $id     The message.
	 *
	 * @return array<string, mixed> The stored row.
	 *
	 * @throws ScheduledMessageRefusal 404 when it is not on this object, 403 when the caller may not cancel it.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function cancellableRow(ObjectEntity $object, string $id): array {
		$row = $this->store->find(id: $id);
		if ($row === null || ($row['objectUuid'] ?? '') !== (string)$object->getUuid()) {
			throw new ScheduledMessageRefusal(message: 'No such scheduled message on this object', status: 404);
		}

		if ($this->isAuthorOf(row: $row) === false && $this->visibility->mayManage(object: $object) === false) {
			throw new ScheduledMessageRefusal(message: 'Only the author or a user who may update the object can cancel this message', status: 403);
		}

		return $row;
	}//end cancellableRow()

	/**
	 * Whether the signed-in caller wrote the stored message.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return bool False for an anonymous caller or a row without that author.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function isAuthorOf(array $row): bool {
		$caller = $this->callerUid();
		return $caller !== null && $caller === ($row['author'] ?? null);
	}//end isAuthorOf()

	/**
	 * The stored state of a message, re-read after a lost compare-and-set.
	 *
	 * @param string $id       The message.
	 * @param string $fallback The state read before.
	 *
	 * @return string The state.
	 */
	private function currentState(string $id, string $fallback): string {
		return (string)($this->store->find(id: $id)['state'] ?? $fallback);
	}//end currentState()

	/**
	 * Write an entry on the bound object's audit trail; nothing for an unbound message.
	 *
	 * @param ObjectEntity|null                                    $object The object.
	 * @param array{action: string, context: array<string, mixed>} $entry  The audit action and what the entry says.
	 *
	 * @return void
	 */
	private function audit(?ObjectEntity $object, array $entry): void {
		if ($object === null) {
			return;
		}

		try {
			$this->auditTrail->writeObjectEvent(entry: new ObjectAuditEntry(object: $object, action: $entry['action'], context: $entry['context']));
		} catch (Throwable $e) {
			$this->logger->warning('[ScheduledMessageScheduler] audit entry failed', ['action' => $entry['action'], 'error' => $e->getMessage()]);
		}
	}//end audit()

	/**
	 * The caller's user id, or null.
	 *
	 * @return string|null
	 */
	private function callerUid(): ?string {
		return $this->session->getUser()?->getUID();
	}//end callerUid()
}//end class
