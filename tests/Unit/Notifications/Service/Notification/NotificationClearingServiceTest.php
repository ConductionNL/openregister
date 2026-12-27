<?php

/**
 * Unit tests for clearing, snoozing and archiving a user's own notices.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTime;
use OCA\OpenRegister\Notifications\Db\NotificationHistory;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService;
use OCA\OpenRegister\Notifications\Db\RecipientNotice;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Notifications\Service\PrincipalDirectory;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use OCP\IGroupManager;

/**
 * Doing the work empties the bell, and archiving is never reading.
 *
 * @coversDefaultClass \OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService
 */
class NotificationClearingServiceTest extends TestCase {

	/**
	 * The dispatched notices, mocked.
	 *
	 * @var NotificationHistoryMapper
	 */
	private NotificationHistoryMapper $mapper;

	/**
	 * The logger the service warns on.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(NotificationHistoryMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * A service acting as the given user.
	 *
	 * @param string|null $uid The acting user's uid, or null for anonymous.
	 * @param INotificationManager|null $bell The in-app notifications, when the test watches them.
	 *
	 * @return NotificationClearingService
	 */
	private function serviceAs(?string $uid, ?INotificationManager $bell = null): NotificationClearingService {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new NotificationClearingService(
			mapper: $this->mapper,
			principals: new PrincipalDirectory($this->createMock(IUserManager::class), $this->createMock(IGroupManager::class), $session),
			logger: $this->logger,
			bell: $bell
		);

	}//end serviceAs()

	/**
	 * A bell that records the notification it was asked to mark processed.
	 *
	 * @param INotification $notification The notification createNotification() hands out.
	 *
	 * @return INotificationManager
	 */
	private function bellHanding(INotification $notification): INotificationManager {
		$bell = $this->createMock(originalClassName: INotificationManager::class);
		$bell->method('createNotification')->willReturn($notification);

		return $bell;

	}//end bellHanding()

	/**
	 * A notice addressed to the given uid.
	 *
	 * @param string $recipient The uid it is addressed to.
	 *
	 * @return NotificationHistory
	 */
	private function notice(string $recipient = 'alice'): NotificationHistory {
		$row = new NotificationHistory();
		$row->setRuleId('case-updated');
		$row->setRecipient($recipient);
		$row->setObjectUuid('uuid-case-1');
		$row->setChannel('nc-notification');
		$row->setStatus('dispatched');
		$row->setDispatchedAt(new DateTime('2026-09-10T09:00:00+00:00'));

		return $row;

	}//end notice()

	/**
	 * Opening an object clears every notice this user holds about it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testOpeningTheObjectClearsItsNotices(): void {
		$this->mapper->expects($this->once())
			->method('markReadForSubject')
			->with(
				$this->equalTo('alice'),
				$this->equalTo('uuid-case-1'),
				$this->equalTo(null)
			)
			->willReturn(3);

		$this->assertSame(3, $this->serviceAs('alice')->clearForObject(objectUuid: 'uuid-case-1'));

	}//end testOpeningTheObjectClearsItsNotices()

	/**
	 * Opening a sub-resource clears only that sub-resource's notices.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testOpeningATabClearsOnlyThatTab(): void {
		$this->mapper->expects($this->once())
			->method('markReadForSubject')
			->with(
				$this->equalTo('alice'),
				$this->equalTo('uuid-case-1'),
				$this->equalTo('files')
			)
			->willReturn(1);

		$this->serviceAs('alice')->clearForSubResource(objectUuid: 'uuid-case-1', subjectId: 'files');

	}//end testOpeningATabClearsOnlyThatTab()

	/**
	 * A sub-resource opened anonymously, or without an id, clears nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testASubResourceClearsOnlyTheCallersOwnNotices(): void {
		$this->mapper->expects($this->never())->method('markReadForSubject');

		$this->assertSame(0, $this->serviceAs(null)->clearForSubResource(objectUuid: 'uuid-case-1', subjectId: 'files'));
		$this->assertSame(0, $this->serviceAs('alice')->clearForSubResource(objectUuid: 'uuid-case-1', subjectId: ''));
		$this->assertSame(0, $this->serviceAs('alice')->clearForSubResource(objectUuid: '', subjectId: 'files'));

	}//end testASubResourceClearsOnlyTheCallersOwnNotices()

	/**
	 * An anonymous read clears nothing, and asks nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testAnAnonymousReadClearsNothing(): void {
		$this->mapper->expects($this->never())->method('markReadForSubject');

		$this->assertSame(0, $this->serviceAs(null)->clearForObject(objectUuid: 'uuid-case-1'));

	}//end testAnAnonymousReadClearsNothing()

	/**
	 * Archiving touches the archive stamp and never the read stamp.
	 *
	 * This is the scenario in one assertion: `markRead` is forbidden on the
	 * mapper for the whole call. Without it, an archive that also wrote
	 * `read_at` would pass every other test here and quietly turn "I do not
	 * want to see this" into "I have dealt with this".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function testArchivingIsNotReading(): void {
		$this->mapper->method('findOwn')->willReturn($this->notice());
		$this->mapper->expects($this->never())->method('markRead');
		$this->mapper->expects($this->never())->method('markReadForSubject');
		$this->mapper->expects($this->once())
			->method('archive')
			->with($this->equalTo(new RecipientNotice(42, 'alice')));

		$row = $this->serviceAs('alice')->archive(id: 42);

		$this->assertNull($row->getReadAt());
		$this->assertFalse($row->jsonSerialize()['read']);

	}//end testArchivingIsNotReading()

	/**
	 * Archiving somebody else's notice is refused, not silently ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function testArchivingSomebodyElsesNoticeIsRefused(): void {
		// The mapper scopes by recipient, so another user's notice does not
		// come back at all and the caller learns nothing about it.
		$this->mapper->method('findOwn')->willReturn(null);
		$this->mapper->expects($this->never())->method('archive');

		$this->expectException(NotAuthorizedException::class);

		$this->serviceAs('bob')->archive(id: 42);

	}//end testArchivingSomebodyElsesNoticeIsRefused()

	/**
	 * A snooze writes the moment and leaves the read state alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function testSnoozingLeavesTheNoticeUnread(): void {
		$this->mapper->method('findOwn')->willReturn($this->notice());
		$this->mapper->expects($this->never())->method('markRead');
		$this->mapper->expects($this->once())->method('snooze');

		$row = $this->serviceAs('alice')->snooze(id: 42, until: new DateTime('2026-09-15T09:00:00+00:00'));

		$this->assertNull($row->getReadAt());

	}//end testSnoozingLeavesTheNoticeUnread()

	/**
	 * A thread is marked read as a whole, by the same write as opening the work.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function testAThreadIsMarkedReadAsAWhole(): void {
		$this->mapper->expects($this->once())
			->method('markReadForSubject')
			->with($this->equalTo('alice'), $this->equalTo('uuid-case-1'), $this->equalTo('files'))
			->willReturn(4);

		$this->assertSame(
			4,
			$this->serviceAs('alice')->markThreadRead(objectUuid: 'uuid-case-1', subjectId: 'files')
		);

	}//end testAThreadIsMarkedReadAsAWhole()

	/**
	 * A notice whose subject was deleted is archived, not marked read.
	 *
	 * Nobody read it, and nobody can, because the thing it points at is gone.
	 * Marking it read would be a claim about a person.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testADeletedSubjectArchivesRatherThanReads(): void {
		$this->mapper->expects($this->never())->method('markReadForSubject');
		$this->mapper->expects($this->once())
			->method('archiveByObject')
			->with($this->equalTo('uuid-case-1'))
			->willReturn(2);

		$this->assertSame(2, $this->serviceAs('alice')->archiveOrphaned(objectUuid: 'uuid-case-1'));

	}//end testADeletedSubjectArchivesRatherThanReads()
	/**
	 * Opening an object also takes the reader's in-app notification about it out of the bell.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testOpeningTheObjectDismissesItsInAppNotification(): void {
		$this->mapper->method('markReadForSubject')->willReturn(1);
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->expects($this->once())->method('setApp')->with('openregister')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('object', 'uuid-case-1')->willReturnSelf();
		$bell = $this->bellHanding(notification: $notification);
		$bell->expects($this->once())->method('markProcessed')->with($notification);

		$this->assertSame(expected: 1, actual: $this->serviceAs(uid: 'alice', bell: $bell)->clearForObject(objectUuid: 'uuid-case-1'));

	}//end testOpeningTheObjectDismissesItsInAppNotification()

	/**
	 * Opening one tab leaves the in-app notification alone: it carries the object, not the tab.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testOpeningATabLeavesTheInAppNotification(): void {
		$this->mapper->method('markReadForSubject')->willReturn(1);
		$bell = $this->createMock(originalClassName: INotificationManager::class);
		$bell->expects($this->never())->method('markProcessed');

		$this->serviceAs(uid: 'alice', bell: $bell)->clearForSubResource(objectUuid: 'uuid-case-1', subjectId: 'files');

	}//end testOpeningATabLeavesTheInAppNotification()

	/**
	 * An anonymous read dismisses nothing, and a failing bell does not take out the read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testTheBellIsBestEffortAndNeverAnonymous(): void {
		$this->mapper->method('markReadForSubject')->willReturn(2);
		$anonymous = $this->createMock(originalClassName: INotificationManager::class);
		$anonymous->expects($this->never())->method('markProcessed');
		$this->serviceAs(uid: null, bell: $anonymous)->clearForObject(objectUuid: 'uuid-case-1');

		$broken = $this->createMock(originalClassName: INotificationManager::class);
		$broken->method('createNotification')->willThrowException(new \RuntimeException(message: 'no bell'));
		$this->assertSame(expected: 2, actual: $this->serviceAs(uid: 'alice', bell: $broken)->clearForObject(objectUuid: 'uuid-case-1'));

	}//end testTheBellIsBestEffortAndNeverAnonymous()

	/**
	 * A bell that fails is said at warning level, naming the object and the error.
	 *
	 * @return void
	 */
	public function testAFailingBellIsLogged(): void {
		$this->mapper->method('markReadForSubject')->willReturn(1);
		$broken = $this->createMock(originalClassName: INotificationManager::class);
		$broken->method('createNotification')->willThrowException(new \RuntimeException(message: 'no bell'));
		$this->logger->expects($this->once())->method('warning')
			->with('[NotificationClearingService] dismissing the in-app notice failed for uuid-case-1: no bell');

		$this->serviceAs(uid: 'alice', bell: $broken)->clearForObject(objectUuid: 'uuid-case-1');

	}//end testAFailingBellIsLogged()

	/**
	 * An empty reader uid clears nothing and dismisses nothing, on either path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	public function testAnEmptyReaderClearsNothing(): void {
		$this->mapper->expects($this->never())->method('markReadForSubject');
		$bell = $this->createMock(originalClassName: INotificationManager::class);
		$bell->expects($this->never())->method('createNotification');
		$service = $this->serviceAs(uid: '', bell: $bell);

		$this->assertSame(expected: 0, actual: $service->clearForObject(objectUuid: 'uuid-case-1'));
		$this->assertSame(expected: 0, actual: $service->clearForSubResource(objectUuid: 'uuid-case-1', subjectId: 'files'));

	}//end testAnEmptyReaderClearsNothing()
}//end class
