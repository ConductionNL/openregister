<?php

/**
 * Unit tests for AdministratorAlerter: one log line and one notification per administrator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Service\Observability\AdministratorAlerter;
use OCA\OpenRegister\Service\Observability\RequestAlert;
use OCA\OpenRegister\Service\Observability\RequestAlertEvaluator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class AdministratorAlerterTest extends TestCase {
	/** @var list<array{string, string, array<string, mixed>, string}> */
	private array $sent = [];

	/** @var list<string> */
	private array $warnings = [];

	public function testEveryAdministratorGetsTheAlertAfterTheLogLine(): void {
		$alert = new RequestAlert(subject: RequestAlertEvaluator::SUBJECT_ERROR_RATE, parameters: ['ratePercent' => 12.5]);

		$this->alerter(admins: ['alice', 'bob'])->raise(alert: $alert, logLine: 'error rate over threshold');

		$this->assertSame(['error rate over threshold'], $this->warnings);
		$this->assertSame(
			[
				['alice', RequestAlertEvaluator::SUBJECT_ERROR_RATE, ['ratePercent' => 12.5], RequestAlertEvaluator::NOTIFICATION_OBJECT],
				['bob', RequestAlertEvaluator::SUBJECT_ERROR_RATE, ['ratePercent' => 12.5], RequestAlertEvaluator::NOTIFICATION_OBJECT],
			],
			$this->sent
		);
	}//end testEveryAdministratorGetsTheAlertAfterTheLogLine()

	public function testWithoutAnAdminGroupOnlyTheLogLineIsWritten(): void {
		$alert = new RequestAlert(subject: RequestAlertEvaluator::SUBJECT_RESPONSE_TIME, parameters: []);

		$this->alerter(admins: null)->raise(alert: $alert, logLine: 'slow');

		$this->assertSame(['slow'], $this->warnings);
		$this->assertSame([], $this->sent);
	}//end testWithoutAnAdminGroupOnlyTheLogLineIsWritten()

	public function testAFailedDeliveryIsLoggedNotThrown(): void {
		$alert = new RequestAlert(subject: RequestAlertEvaluator::SUBJECT_ERROR_RATE, parameters: []);

		$this->alerter(admins: ['alice'], failing: true)->raise(alert: $alert, logLine: 'error rate over threshold');

		$this->assertSame(
			['error rate over threshold', '[Observability] request alert could not be delivered: no notifications app'],
			$this->warnings
		);
		$this->assertSame([], $this->sent);
	}//end testAFailedDeliveryIsLoggedNotThrown()

	/**
	 * @param list<string>|null $admins  The administrators, or null for no admin group.
	 * @param bool              $failing Whether delivery throws.
	 */
	private function alerter(?array $admins, bool $failing = false): AdministratorAlerter {
		$notifications = $this->createMock(INotificationManager::class);
		$notifications->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());
		$notifications->method('notify')->willReturnCallback(
			function (INotification $notification) use ($failing): void {
				if ($failing === true) {
					throw new RuntimeException('no notifications app');
				}

				$this->sent[] = [
					$notification->getUser(),
					$notification->getSubject(),
					$notification->getSubjectParameters(),
					$notification->getObjectType(),
				];
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$group  = null;
		if ($admins !== null) {
			$users = [];
			foreach ($admins as $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$users[] = $user;
			}

			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn($users);
		}

		$groups->method('get')->with('admin')->willReturn($group);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1765000000);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new AdministratorAlerter(notifications: $notifications, groups: $groups, time: $time, logger: $logger);
	}//end alerter()

	private function notification(): INotification {
		$state = ['user' => '', 'subject' => '', 'parameters' => [], 'object' => ''];
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->with('openregister')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnCallback(
			function (string $type, string $id) use (&$state, $notification): INotification {
				$state['object'] = $type;
				return $notification;
			}
		);
		$notification->method('setUser')->willReturnCallback(
			function (string $user) use (&$state, $notification): INotification {
				$state['user'] = $user;
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use (&$state, $notification): INotification {
				$state['subject'] = $subject;
				$state['parameters'] = $parameters;
				return $notification;
			}
		);
		$notification->method('getUser')->willReturnCallback(static function () use (&$state): string {
			return $state['user'];
		});
		$notification->method('getSubject')->willReturnCallback(static function () use (&$state): string {
			return $state['subject'];
		});
		$notification->method('getSubjectParameters')->willReturnCallback(static function () use (&$state): array {
			return $state['parameters'];
		});
		$notification->method('getObjectType')->willReturnCallback(static function () use (&$state): string {
			return $state['object'];
		});

		return $notification;
	}//end notification()
}//end class
