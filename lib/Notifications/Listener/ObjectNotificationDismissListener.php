<?php

/**
 * Takes an object's bell notifications away when the object is deleted.
 *
 * Every Nextcloud notification OpenRegister writes about an object is keyed on
 * (openregister, object, uuid). Once the object is deleted that notification
 * points at something nobody can open, so it leaves every user's bell. A soft
 * delete counts too: the object no longer opens from the bell's link, and a
 * restore does not need the old alert back. Best-effort: a failure here never
 * blocks the deletion.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Notifications\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Listener;

use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Marks every user's notifications about a deleted object processed.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-system-must-integrate-with-nextclouds-inotificationmanager-for-in-app-notifications
 *
 * @template-implements IEventListener<ObjectDeletedEvent>
 */
final class ObjectNotificationDismissListener implements IEventListener {

	/**
	 * The object type every OpenRegister notification about an object carries.
	 */
	public const OBJECT_TYPE = 'object';

	/**
	 * Constructor.
	 *
	 * @param INotificationManager $bell   The Nextcloud notification manager.
	 * @param LoggerInterface      $logger PSR logger.
	 */
	public function __construct(
		private readonly INotificationManager $bell,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dismiss the deleted object's notifications for all users.
	 *
	 * The notification carries no user, so `markProcessed()` matches every
	 * user's notification with this app, object type and object id, and leaves
	 * other objects' notifications alone.
	 *
	 * @param Event $event Dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-system-must-integrate-with-nextclouds-inotificationmanager-for-in-app-notifications
	 *
	 * @listener-placement inline cheap-bounded — one indexed delete on the notifications table, keyed on app,
	 *   object type and id; a user who reloads the bell right after the delete must not see the dead link.
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectDeletedEvent) === false) {
			return;
		}

		try {
			$uuid = (string)($event->getObject()->getUuid() ?? '');
			if ($uuid !== '') {
				$this->dismiss(uuid: $uuid);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(sprintf('[ObjectNotificationDismissListener] dismiss skipped: %s', $e->getMessage()));
		}
	}//end handle()

	/**
	 * Mark the notifications about one object processed.
	 *
	 * @param string $uuid The deleted object's uuid.
	 *
	 * @return void
	 */
	private function dismiss(string $uuid): void {
		$notification = $this->bell->createNotification();
		$notification->setApp('openregister')->setObject(self::OBJECT_TYPE, $uuid);
		$this->bell->markProcessed($notification);
	}//end dismiss()
}//end class
