<?php

/**
 * Keeps email links in step when the Nextcloud Mail app removes, moves or stores messages.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\EmailLinkReconciler;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reconciles the email links of the Mail account an event names.
 *
 * - `BeforeMessageDeletedEvent` on the account's trash: the message is about to
 *   be expunged, so its links move to another stored copy or are removed.
 * - `MessageDeletedEvent`: Mail dropped the cached row of a deleted or moved
 *   message; links move to a stored copy when there is one.
 * - `SynchronizationEvent`: Mail synced the account and may have stored the
 *   copy of a moved message; links still waiting for one move to it.
 *
 * Mail's events are read through their getters, so the listener needs no Mail
 * class; a failure is logged and never stops Mail.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class MailMessageLinksListener implements IEventListener {

	/**
	 * Mail's events this listener handles, by name: Mail may not be installed.
	 */
	public const EVENTS = [
		self::BEFORE_DELETE,
		'OCA\\Mail\\Events\\MessageDeletedEvent',
		'OCA\\Mail\\Events\\SynchronizationEvent',
	];

	/**
	 * Run after Mail's own listeners, which drop or store the cached rows.
	 */
	public const PRIORITY = -1;

	/**
	 * Mail's event before it deletes a message.
	 */
	private const BEFORE_DELETE = 'OCA\\Mail\\Events\\BeforeMessageDeletedEvent';

	/**
	 * Constructor.
	 *
	 * @param EmailLinkReconciler $reconciler The link reconciliation.
	 * @param LoggerInterface     $logger     Logger for diagnostics.
	 */
	public function __construct(
		private readonly EmailLinkReconciler $reconciler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reconcile the links of the event's account.
	 *
	 * @param Event $event One of Mail's message events.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$account = $this->call(subject: $event, method: 'getAccount');
		$accountId = $this->call(subject: $account, method: 'getId');
		if (is_object($account) === false || is_int($accountId) === false || $accountId <= 0) {
			return;
		}

		try {
			$tally = $this->reconcile(event: $event, account: $account, accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('[MailMessageLinks] could not reconcile email links of account ' . $accountId . ': ' . $e->getMessage());
			return;
		}

		$this->logTally(accountId: $accountId, tally: $tally);
	}//end handle()

	/**
	 * Log what a reconcile changed, when it changed anything.
	 *
	 * @param int                                                    $accountId The account id.
	 * @param array{kept: int, repointed: int, removed: int}|null $tally     What happened, or null when nothing was done.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	private function logTally(int $accountId, ?array $tally): void {
		if ($tally === null || ($tally['repointed'] <= 0 && $tally['removed'] <= 0)) {
			return;
		}

		$this->logger->info(
			'[MailMessageLinks] account ' . $accountId . ': ' . $tally['repointed'] . ' email links repointed, ' . $tally['removed'] . ' removed'
		);
	}//end logTally()

	/**
	 * Reconcile for one event: a delete from the trash releases that message, any other event repoints.
	 *
	 * @param Event  $event     The event.
	 * @param object $account   Mail's account.
	 * @param int    $accountId The account id.
	 *
	 * @return array{kept: int, repointed: int, removed: int}|null What happened, or null when nothing was done.
	 */
	private function reconcile(Event $event, object $account, int $accountId): ?array {
		if (is_a($event, self::BEFORE_DELETE) === false) {
			return $this->reconciler->reconcileAccount(mailAccountId: $accountId);
		}

		$mailboxId = $this->call(subject: $this->call(subject: $event, method: 'getMailbox'), method: 'getId');
		$trashId = $this->call(subject: $this->call(subject: $account, method: 'getMailAccount'), method: 'getTrashMailboxId');
		$uid = $this->call(subject: $event, method: 'getUid');
		if ($this->isTrashedMessage(mailboxId: $mailboxId, trashId: $trashId, uid: $uid) === false) {
			return null;
		}

		return $this->reconciler->releaseMessage(mailAccountId: $accountId, mailboxId: $mailboxId, uid: $uid);
	}//end reconcile()

	/**
	 * Whether the deleted message is a known message in the account's trash.
	 *
	 * @param mixed $mailboxId The id of the mailbox it was deleted from.
	 * @param mixed $trashId   The id of the account's trash mailbox.
	 * @param mixed $uid       The message's uid.
	 *
	 * @return bool True when both ids are known and the mailbox is the trash.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	private function isTrashedMessage(mixed $mailboxId, mixed $trashId, mixed $uid): bool {
		return is_int($mailboxId) === true && $mailboxId === $trashId && is_int($uid) === true;
	}//end isTrashedMessage()

	/**
	 * Call a getter on a value when it has one.
	 *
	 * Mail's entities answer most getters through `__call`, so a callable
	 * check is used rather than `method_exists()`.
	 *
	 * @param mixed  $subject The value.
	 * @param string $method  The getter.
	 *
	 * @return mixed What it answers, or null.
	 */
	private function call(mixed $subject, string $method): mixed {
		if (is_object($subject) === false || is_callable([$subject, $method]) === false) {
			return null;
		}

		return $subject->$method();
	}//end call()
}//end class
