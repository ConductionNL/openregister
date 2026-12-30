<?php

/**
 * Unit tests for ObjectNotificationDismissListener.
 *
 * @category Tests\Unit\Listener
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Listener;

use ArrayObject;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Notifications\Listener\ObjectNotificationDismissListener;
use OCP\EventDispatcher\Event;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A deleted object's notifications leave every bell; other objects' stay.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#scenario-dismiss-notifications-when-object-is-deleted
 */
class ObjectNotificationDismissListenerTest extends TestCase {

	/**
	 * The notifications passed to markProcessed(), as [app, objectType, objectId, user].
	 *
	 * @var list<array{0: ?string, 1: ?string, 2: ?string, 3: ?string}>
	 */
	private array $processed = [];

	/**
	 * What each notification the bell created was keyed on, by its object id.
	 *
	 * @var array<int, ArrayObject<int, ?string>>
	 */
	private array $keys = [];

	/**
	 * A bell that records what each processed notification was keyed on.
	 *
	 * @return INotificationManager
	 */
	private function bell(): INotificationManager {
		$bell = $this->createMock(originalClassName: INotificationManager::class);
		$bell->method('createNotification')->willReturnCallback(fn () => $this->recordingNotification());
		$bell->method('markProcessed')->willReturnCallback(
			function (INotification $notification): void {
				$this->processed[] = $this->keys[spl_object_id($notification)]->getArrayCopy();
			}
		);

		return $bell;
	}//end bell()

	/**
	 * A notification that keeps the app, object and user it was given.
	 *
	 * @return INotification
	 */
	private function recordingNotification(): INotification {
		$notification = $this->createMock(originalClassName: INotification::class);
		$keys         = new ArrayObject([null, null, null, null]);
		$this->keys[spl_object_id($notification)] = $keys;
		$notification->method('setApp')->willReturnCallback(
			static function (string $app) use ($notification, $keys) {
				$keys[0] = $app;
				return $notification;
			}
		);
		$notification->method('setObject')->willReturnCallback(
			static function (string $type, string $id) use ($notification, $keys) {
				$keys[1] = $type;
				$keys[2] = $id;
				return $notification;
			}
		);
		$notification->method('setUser')->willReturnCallback(
			static function (string $user) use ($notification, $keys) {
				$keys[3] = $user;
				return $notification;
			}
		);

		return $notification;
	}//end recordingNotification()

	/**
	 * A deleted object with this uuid.
	 *
	 * @param string|null $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		if ($uuid !== null) {
			$object->setUuid($uuid);
		}

		return $object;
	}//end object()

	/**
	 * Deleting melding-5 marks every user's notifications about melding-5 processed, and no others.
	 *
	 * @return void
	 */
	public function testDeletingAnObjectDismissesItsNotificationsForEveryUser(): void {
		$listener = new ObjectNotificationDismissListener(bell: $this->bell(), logger: new NullLogger());
		$listener->handle(event: new ObjectDeletedEvent(object: $this->object(uuid: 'melding-5')));

		// One call, keyed on this object only, without a user so every user's bell is cleared.
		$this->assertSame(expected: [['openregister', 'object', 'melding-5', null]], actual: $this->processed);
	}//end testDeletingAnObjectDismissesItsNotificationsForEveryUser()

	/**
	 * A soft delete dismisses too: the bell's link no longer opens the object.
	 *
	 * @return void
	 */
	public function testASoftDeleteDismissesToo(): void {
		$listener = new ObjectNotificationDismissListener(bell: $this->bell(), logger: new NullLogger());
		$listener->handle(event: (new ObjectDeletedEvent(object: $this->object(uuid: 'melding-6')))->asSoft());

		$this->assertSame(expected: [['openregister', 'object', 'melding-6', null]], actual: $this->processed);
	}//end testASoftDeleteDismissesToo()

	/**
	 * Two deletes dismiss each object's own notifications, never the other's.
	 *
	 * @return void
	 */
	public function testEachDeleteTouchesOnlyItsOwnObject(): void {
		$listener = new ObjectNotificationDismissListener(bell: $this->bell(), logger: new NullLogger());
		$listener->handle(event: new ObjectDeletedEvent(object: $this->object(uuid: 'melding-5')));
		$listener->handle(event: new ObjectDeletedEvent(object: $this->object(uuid: 'melding-7')));

		$this->assertSame(expected: ['melding-5', 'melding-7'], actual: array_column($this->processed, 2));
	}//end testEachDeleteTouchesOnlyItsOwnObject()

	/**
	 * Other events and objects without a uuid dismiss nothing.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEventsAndObjectsWithoutUuid(): void {
		$listener = new ObjectNotificationDismissListener(bell: $this->bell(), logger: new NullLogger());
		$listener->handle(event: new Event());
		$listener->handle(event: new ObjectDeletedEvent(object: $this->object(uuid: null)));

		$this->assertSame(expected: [], actual: $this->processed);
	}//end testIgnoresOtherEventsAndObjectsWithoutUuid()

	/**
	 * A failing notification manager never breaks the deletion.
	 *
	 * @return void
	 */
	public function testAFailingBellDoesNotThrow(): void {
		$bell = $this->createMock(originalClassName: INotificationManager::class);
		$bell->method('createNotification')->willReturnCallback(fn () => $this->recordingNotification());
		$bell->expects($this->once())->method('markProcessed')->willThrowException(new RuntimeException('db down'));

		$listener = new ObjectNotificationDismissListener(bell: $bell, logger: new NullLogger());
		$listener->handle(event: new ObjectDeletedEvent(object: $this->object(uuid: 'melding-5')));
	}//end testAFailingBellDoesNotThrow()
}//end class
