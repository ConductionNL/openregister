<?php

/**
 * Logs a request alert and notifies every administrator of it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The delivery half of the request alerts: a log line, then one notification per administrator.
 */
class AdministratorAlerter {
	/**
	 * Constructor.
	 *
	 * @param INotificationManager $notifications Sends the alerts.
	 * @param IGroupManager        $groups        Finds the administrators.
	 * @param ITimeFactory         $time          Dates the notifications.
	 * @param LoggerInterface      $logger        Logs a crossed threshold and a failed delivery.
	 */
	public function __construct(
		private readonly INotificationManager $notifications,
		private readonly IGroupManager $groups,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log a threshold that started being crossed and alert every administrator; a delivery failure is logged, never thrown.
	 *
	 * @param RequestAlert $alert   The alert.
	 * @param string       $logLine The warning to log.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	public function raise(RequestAlert $alert, string $logLine): void {
		$this->logger->warning($logLine);
		try {
			$admins = $this->groups->get('admin');
			if ($admins === null) {
				return;
			}

			foreach ($admins->getUsers() as $user) {
				$this->notifyOne(userId: $user->getUID(), alert: $alert);
			}
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] request alert could not be delivered: '.$e->getMessage());
		}
	}//end raise()

	/**
	 * Send one alert to one administrator.
	 *
	 * @param string       $userId The administrator.
	 * @param RequestAlert $alert  The alert.
	 *
	 * @return void
	 */
	private function notifyOne(string $userId, RequestAlert $alert): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp(AppIdentity::APP_ID)
			->setUser($userId)
			->setDateTime(new DateTime('@'.$this->time->getTime()))
			->setObject(RequestAlertEvaluator::NOTIFICATION_OBJECT, $alert->subject)
			->setSubject($alert->subject, $alert->parameters);
		$this->notifications->notify($notification);
	}//end notifyOne()
}//end class
