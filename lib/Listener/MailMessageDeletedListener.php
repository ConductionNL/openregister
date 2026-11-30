<?php

/**
 * Cleans up email links when the Nextcloud Mail app removes a message.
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
 * Reconciles the links of the account a Mail `MessageDeletedEvent` names.
 *
 * Mail dispatches the event after it removed a message from a mailbox: on a
 * delete from the trash, where the message row is gone, and on a move
 * (including to the trash), where the row keeps its id. The event carries
 * the IMAP uid, not the row id, so the account's links are checked against
 * the rows Mail still stores instead. The event is read through its getters,
 * so the listener needs no Mail class; a failure is logged and never stops
 * Mail's delete.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class MailMessageDeletedListener implements IEventListener {

	/**
	 * The Mail app's event, by name: Mail may not be installed.
	 */
	public const EVENT = 'OCA\\Mail\\Events\\MessageDeletedEvent';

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
	 * @param Event $event The Mail message-deleted event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function handle(Event $event): void {
		$accountId = $this->accountIdOf(event: $event);
		if ($accountId === null) {
			return;
		}

		try {
			$tally = $this->reconciler->reconcileAccount(mailAccountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('[MailMessageDeleted] could not reconcile email links of account ' . $accountId . ': ' . $e->getMessage());
			return;
		}

		if ($tally['repointed'] > 0 || $tally['removed'] > 0) {
			$this->logger->info(
				'[MailMessageDeleted] account ' . $accountId . ': ' . $tally['repointed'] . ' email links repointed, ' . $tally['removed'] . ' removed'
			);
		}
	}//end handle()

	/**
	 * The Mail account id from `getAccount()->getId()`, or null when the event has none.
	 *
	 * @param Event $event The event.
	 *
	 * @return int|null The account id.
	 */
	private function accountIdOf(Event $event): ?int {
		if (method_exists($event, 'getAccount') === false) {
			return null;
		}

		$account = $event->getAccount();
		if (is_object($account) === false || method_exists($account, 'getId') === false) {
			return null;
		}

		$accountId = $account->getId();
		if (is_int($accountId) === false || $accountId <= 0) {
			return null;
		}

		return $accountId;
	}//end accountIdOf()
}//end class
