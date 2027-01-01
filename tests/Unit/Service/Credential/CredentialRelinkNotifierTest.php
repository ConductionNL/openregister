<?php

/**
 * Unit tests for CredentialRelinkNotifier: the event, the owner notification and best-effort failures.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Event\CredentialRelinkRequiredEvent;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The announcement of a lost OAuth2 grant.
 */
final class CredentialRelinkNotifierTest extends TestCase {

	/**
	 * The event dispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher $dispatcher;

	/**
	 * The notification manager.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager $manager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The notifier under test.
	 *
	 * @var CredentialRelinkNotifier
	 */
	private CredentialRelinkNotifier $notifier;

	/**
	 * Build the notifier over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->manager    = $this->createMock(INotificationManager::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->notifier   = new CredentialRelinkNotifier(
			eventDispatcher: $this->dispatcher,
			notifications: $this->manager,
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * A notification mock whose fluent setters return itself.
	 *
	 * @return INotification&MockObject
	 */
	private function fluentNotification(): INotification {
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		return $notification;
	}//end fluentNotification()

	/**
	 * The event is dispatched as given and the owner is told with the provider under both keys.
	 *
	 * @return void
	 */
	public function testDispatchesTheEventAndNotifiesTheOwner(): void {
		$event = new CredentialRelinkRequiredEvent(credentialId: 'cred-1', provider: 'Acme', owner: 'alice', reason: 'invalid_grant');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with($event);

		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setApp')->with('openregister')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects($this->once())->method('setDateTime')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('brokered_credential', 'cred-1')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')
			->with('credential_relink_needed', ['provider' => 'Acme', 'connection' => 'Acme'])
			->willReturnSelf();
		$this->manager->method('createNotification')->willReturn($notification);
		$this->manager->expects($this->once())->method('notify')->with($notification);

		$this->notifier->announce(event: $event);
	}//end testDispatchesTheEventAndNotifiesTheOwner()

	/**
	 * With no owner the event still goes out, and nobody is notified.
	 *
	 * @return void
	 */
	public function testAnEventWithoutOwnerIsNotNotified(): void {
		$event = new CredentialRelinkRequiredEvent(credentialId: 'cred-2', provider: 'Acme', owner: '', reason: 'invalid_grant');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->with($event);
		$this->manager->expects($this->never())->method('createNotification');
		$this->manager->expects($this->never())->method('notify');

		$this->notifier->announce(event: $event);
	}//end testAnEventWithoutOwnerIsNotNotified()

	/**
	 * A listener that throws is logged and does not stop the owner notification.
	 *
	 * @return void
	 */
	public function testAFailingDispatchIsLoggedAndTheOwnerIsStillTold(): void {
		$event = new CredentialRelinkRequiredEvent(credentialId: 'cred-3', provider: 'Acme', owner: 'bob', reason: 'invalid_grant');
		$this->dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('event dispatch failed: listener broke'));
		$this->manager->method('createNotification')->willReturn($this->fluentNotification());
		$this->manager->expects($this->once())->method('notify');

		$this->notifier->announce(event: $event);
	}//end testAFailingDispatchIsLoggedAndTheOwnerIsStillTold()

	/**
	 * A notification that cannot be sent is logged and never reaches the caller.
	 *
	 * @return void
	 */
	public function testAFailingNotificationIsLoggedNotThrown(): void {
		$event = new CredentialRelinkRequiredEvent(credentialId: 'cred-4', provider: 'Acme', owner: 'carol', reason: 'invalid_grant');
		$this->manager->method('createNotification')->willReturn($this->fluentNotification());
		$this->manager->method('notify')->willThrowException(new RuntimeException('app down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('notification failed: app down'));

		$this->notifier->announce(event: $event);
	}//end testAFailingNotificationIsLoggedNotThrown()
}//end class
