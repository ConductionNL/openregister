<?php

declare(strict_types=1);

/**
 * OwnershipPreviousOwnerNotice Unit Tests.
 *
 * When the previous owner of a record is told about a handover, with which subject, and
 * the five cases in which nobody is told.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-ownership/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\ObjectOwnerWriter;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipCaller;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\OwnershipHandoverNotifier;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipPreviousOwnerNotice;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipWriters;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for OwnershipPreviousOwnerNotice.
 */
class OwnershipPreviousOwnerNoticeTest extends TestCase {

	/**
	 * The notification manager the notifier sends through.
	 *
	 * @var IManager&MockObject
	 */
	private IManager&MockObject $notifications;

	/**
	 * The user manager that says whether the previous owner still exists.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The session of the acting user.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The subject the last sent notification carried, or null when nothing was sent.
	 *
	 * @var array<string, string|null>|null
	 */
	private ?array $sentSubject = null;

	/**
	 * The user the last sent notification went to.
	 *
	 * @var string|null
	 */
	private ?string $sentTo = null;

	/**
	 * The notice under test.
	 *
	 * @var OwnershipPreviousOwnerNotice
	 */
	private OwnershipPreviousOwnerNotice $notice;

	/**
	 * Wire the notice over a mocked notification manager, user manager and session.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->notifications = $this->createMock(IManager::class);
		$this->users         = $this->createMock(IUserManager::class);
		$this->session       = $this->createMock(IUserSession::class);

		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setUser')->willReturnCallback(
			function (string $user) use ($notification) {
				$this->sentTo = $user;
				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use ($notification) {
				$this->assertSame(ObjectOwnershipService::NOTIFICATION_SUBJECT, $subject);
				$this->sentSubject = $parameters;
				return $notification;
			}
		);
		$this->notifications->method('createNotification')->willReturn($notification);

		$caller = new OwnershipCaller(
			guards: new OwnershipGuards(
				userSession: $this->session,
				grantManage: $this->createMock(GrantManageGuard::class),
				permissions: $this->createMock(PermissionHandlerInterface::class)
			),
			sources: new OwnershipSources(
				directory: new PrincipalDirectory($this->users, $this->createMock(IGroupManager::class)),
				lookup: new ObjectLookup(
					$this->createMock(MagicMapperInterface::class),
					$this->createMock(RegisterMapperInterface::class),
					$this->createMock(SchemaMapperInterface::class)
				)
			)
		);

		$notifier = new OwnershipHandoverNotifier(
			writers: new OwnershipWriters(
				ownerWriter: $this->createMock(ObjectOwnerWriter::class),
				authorizationWriter: $this->createMock(ObjectAuthorizationWriter::class),
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				notificationManager: $this->notifications
			),
			log: new OwnershipLog($this->createMock(LoggerInterface::class))
		);

		$this->notice = new OwnershipPreviousOwnerNotice(notifier: $notifier, caller: $caller);
	}//end setUp()

	/**
	 * A record owned by the given user, with an optional name.
	 *
	 * @param string|null $owner The previous owner.
	 * @param string|null $name  The record's name.
	 *
	 * @return OwnedRecord
	 */
	private function record(?string $owner, ?string $name='Permit 42'): OwnedRecord {
		$object = new ObjectEntity();
		$object->setUuid('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
		$object->setOwner($owner);
		$object->setName($name);
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $object);
	}//end record()

	/**
	 * Sign the given user in as the caller, or nobody for null.
	 *
	 * @param string|null $uid The caller's uid.
	 *
	 * @return void
	 */
	private function signIn(?string $uid): void {
		if ($uid === null) {
			$this->session->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The previous owner is told who took the record, by whom, with the record's name.
	 *
	 * @return void
	 */
	public function testPreviousOwnerIsToldWhoTookIt(): void {
		$this->signIn('admin');
		$this->users->method('userExists')->with('alice')->willReturn(true);
		$this->notifications->expects($this->once())->method('notify');

		$this->notice->tell($this->record('alice'), new OwnershipHandover(newOwner: 'bob', cascade: false));

		$this->assertSame('alice', $this->sentTo);
		$this->assertSame(
			[
				'objectTitle'   => 'Permit 42',
				'objectUuid'    => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
				'previousOwner' => 'alice',
				'newOwner'      => 'bob',
				'actor'         => 'admin',
			],
			$this->sentSubject
		);
	}//end testPreviousOwnerIsToldWhoTookIt()

	/**
	 * Without a name the record is titled by its uuid, and without a session user the new owner is the actor.
	 *
	 * @return void
	 */
	public function testUnnamedRecordAndNoCallerFallBack(): void {
		$this->signIn(null);
		$this->users->method('userExists')->willReturn(true);

		$this->notice->tell($this->record('alice', null), new OwnershipHandover(newOwner: 'bob', cascade: false));

		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $this->sentSubject['objectTitle']);
		$this->assertSame('bob', $this->sentSubject['actor']);
	}//end testUnnamedRecordAndNoCallerFallBack()

	/**
	 * Nobody is told when there was no previous owner, an empty one, or the previous owner took it.
	 *
	 * @return void
	 */
	public function testNoNoticeWithoutADifferentPreviousOwner(): void {
		$this->signIn('admin');
		$this->users->method('userExists')->willReturn(true);
		$this->notifications->expects($this->never())->method('notify');

		$handover = new OwnershipHandover(newOwner: 'alice', cascade: false);
		$this->notice->tell($this->record(null), $handover);
		$this->notice->tell($this->record(''), $handover);
		$this->notice->tell($this->record('alice'), $handover);

		$this->assertNull($this->sentSubject);
	}//end testNoNoticeWithoutADifferentPreviousOwner()

	/**
	 * Nobody is told when the previous owner is no longer a user (a system holder, a deleted account).
	 *
	 * @return void
	 */
	public function testNoNoticeWhenPreviousOwnerIsNotAUser(): void {
		$this->signIn('admin');
		$this->users->expects($this->once())->method('userExists')->with('system')->willReturn(false);
		$this->notifications->expects($this->never())->method('notify');

		$this->notice->tell($this->record('system'), new OwnershipHandover(newOwner: 'bob', cascade: false));
	}//end testNoNoticeWhenPreviousOwnerIsNotAUser()

	/**
	 * A handover quiet for its caller tells nobody when the caller gave the record away,
	 * but still tells another previous owner.
	 *
	 * @return void
	 */
	public function testQuietHandoverOnlySilencesTheCaller(): void {
		$this->signIn('alice');
		$this->users->method('userExists')->willReturn(true);
		$this->notifications->expects($this->once())->method('notify');

		$handover = new OwnershipHandover(newOwner: 'bob', cascade: false);
		$handover->quietForCaller = true;

		$this->notice->tell($this->record('alice'), $handover);
		$this->assertNull($this->sentSubject);

		$this->notice->tell($this->record('carol'), $handover);
		$this->assertSame('carol', $this->sentTo);
	}//end testQuietHandoverOnlySilencesTheCaller()

	/**
	 * Without the quiet flag the caller who gave the record away is told like anyone else.
	 *
	 * @return void
	 */
	public function testLoudHandoverTellsTheCallerToo(): void {
		$this->signIn('alice');
		$this->users->method('userExists')->willReturn(true);
		$this->notifications->expects($this->once())->method('notify');

		$this->notice->tell($this->record('alice'), new OwnershipHandover(newOwner: 'bob', cascade: false));

		$this->assertSame('alice', $this->sentTo);
	}//end testLoudHandoverTellsTheCallerToo()
}//end class
