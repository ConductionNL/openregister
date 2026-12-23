<?php

/**
 * The Nextcloud notification channel of a view alert.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTime;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends one notification per recipient of a crossed view alert, for {@see ViewAlertCrossedListener}.
 * A recipient that cannot be notified is logged and the others still are.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */
final class ViewAlertNotifier {

	/**
	 * Constructor.
	 *
	 * @param INotificationManager $notifications The Nextcloud notification manager.
	 * @param LoggerInterface      $logger        Logs a recipient that could not be notified.
	 */
	public function __construct(
		private readonly INotificationManager $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Put the crossing in each recipient's Nextcloud notifications.
	 *
	 * @param ViewAlertDeliveryRun $run The delivery: recipients and the subject parameters Notifier renders.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
	 */
	public function notifyAll(ViewAlertDeliveryRun $run): void {
		$parameters = $run->parameters;
		foreach ($run->uids as $uid) {
			try {
				$this->notifyOne(uid: $uid, parameters: $parameters);
			} catch (Throwable $e) {
				$this->logger->warning(
					'[ViewAlertCrossedListener] View {view} alert could not notify {uid}: {error}',
					['view' => $parameters['viewId'], 'uid' => $uid, 'error' => $e->getMessage()]
				);
			}
		}
	}//end notifyAll()

	/**
	 * Raise the notification for one recipient.
	 *
	 * @param string               $uid        The recipient.
	 * @param array<string, mixed> $parameters The subject parameters Notifier renders.
	 *
	 * @return void
	 */
	private function notifyOne(string $uid, array $parameters): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp('openregister')
			->setUser($uid)
			->setDateTime(new DateTime())
			->setObject('view', (string)$parameters['viewId'])
			->setSubject(ViewAlertCrossedListener::SUBJECT, $parameters);
		$this->notifications->notify($notification);
	}//end notifyOne()
}//end class
