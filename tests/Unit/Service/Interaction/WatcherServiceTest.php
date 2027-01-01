<?php

/**
 * Unit tests for the watcher subscription primitive.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Db\Watcher;
use OCA\OpenRegister\Notifications\Db\WatcherMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Interaction\AddressedObject;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use OCA\OpenRegister\Service\Interaction\WatcherCaller;
use OCA\OpenRegister\Service\Interaction\WatcherStore;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The three permission postures, and the memo.
 *
 * Each test names the CONSEQUENCE — "the row is written", "the call is
 * refused", "the second lookup costs no query" — rather than the mechanism,
 * because a service that quietly does nothing looks identical to one that
 * worked when only the mechanism is asserted.
 */
#[CoversClass(\OCA\OpenRegister\Service\Interaction\WatcherService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\Watcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Interaction\AddressedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Interaction\WatcherCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Interaction\WatcherStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
class WatcherServiceTest extends TestCase {

	/**
	 * The watcher rows, mocked.
	 *
	 * @var WatcherMapper
	 */
	private WatcherMapper $mapper;

	/**
	 * The RBAC evaluator, mocked.
	 *
	 * @var PermissionHandler
	 */
	private PermissionHandler $permissions;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(WatcherMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
	}//end setUp()

	/**
	 * An object owned by `owner`, in a resolvable schema.
	 *
	 * @param string|null $owner The object's owner uid.
	 *
	 * @return ObjectEntity
	 */
	private function makeObject(?string $owner = 'owner'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-case-1');
		$object->setSchema('777');
		$object->setOwner($owner);


		return $object;
	}//end makeObject()

	/**
	 * A service acting as the given user, in the given groups.
	 *
	 * @param string|null $uid The calling uid, or null for anonymous.
	 * @param array<int, string> $groups The caller's groups.
	 *
	 * @return WatcherService
	 */
	private function makeService(?string $uid = 'alice', array $groups = []): WatcherService {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn(new Schema());

		return new WatcherService(
			new WatcherStore($this->mapper, $schemaMapper, $this->createMock(LoggerInterface::class)),
			new WatcherCaller($session, $groupManager),
			$this->permissions,
			$this->scopeAccess()
		);
	}//end makeService()

	/**
	 * Following writes a row for the calling user, on the object they named.
	 *
	 * @return void
	 */
	public function testWatchingSubscribesTheCaller(): void {
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('alice', 'uuid-case-1', 'zaken', 'zaak'), null)
			->willReturn(new Watcher());

		$this->makeService()->watch(new AddressedObject($this->makeObject(), 'zaken', 'zaak'));
	}//end testWatchingSubscribesTheCaller()

	/**
	 * `{"notify": false}` keeps the follow and passes the switch to the row.
	 *
	 * @return void
	 */
	public function testWatchWithNotifyFalseKeepsTheFollowQuiet(): void {
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('alice', 'uuid-case-1', 'zaken', 'zaak'), false)
			->willReturn(new Watcher());

		$this->makeService()->watch(new AddressedObject($this->makeObject(), 'zaken', 'zaak'), false);
	}//end testWatchWithNotifyFalseKeepsTheFollowQuiet()

	/**
	 * The deprecated star follows quietly when the caller did not follow yet.
	 *
	 * @return void
	 */
	public function testFollowQuietlyWritesAQuietFollow(): void {
		$this->mapper->method('findOne')->willReturn(null);
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('alice', 'uuid-case-1', 'zaken', 'zaak'), false)
			->willReturn(new Watcher());

		$this->makeService()->followQuietlyAt(new AddressedObject($this->makeObject(), 'zaken', 'zaak'));
	}//end testFollowQuietlyWritesAQuietFollow()

	/**
	 * Starring a case you already follow does not mute it.
	 *
	 * @return void
	 */
	public function testStarringAFollowedObjectKeepsItsNotifySetting(): void {
		$existing = new Watcher();
		$existing->setNotify(true);
		$this->mapper->method('findOne')->willReturn($existing);
		$this->mapper->expects($this->never())->method('subscribe');

		$this->assertTrue(
			$this->makeService()->followQuietlyAt(new AddressedObject($this->makeObject(), 'zaken', 'zaak'))->notifies()
		);
	}//end testStarringAFollowedObjectKeepsItsNotifySetting()

	/**
	 * An assignee follows with notifications on, whoever the caller is.
	 *
	 * @return void
	 */
	public function testFollowAssignedSwitchesNotificationsOn(): void {
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('jan', 'uuid-case-1', 'zaken', 'zaak'), true)
			->willReturn(new Watcher());

		$this->makeService()->followAssigned(new AddressedObject(object: $this->makeObject(), register: 'zaken', schema: 'zaak'), 'jan');
	}//end testFollowAssignedSwitchesNotificationsOn()

	/**
	 * The follows port's assignee follow is the same notifying follow as followAssigned().
	 *
	 * @return void
	 */
	public function testFollowAssigneeIsTheNotifyingAssignedFollow(): void {
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('jan', 'uuid-case-1', 'zaken', 'zaak'), true)
			->willReturn(new Watcher());

		$service = $this->makeService();
		$this->assertInstanceOf(ObjectFollowsInterface::class, $service);
		$object = $this->makeObject();
		$object->setRegister('zaken');
		$object->setSchema('zaak');
		$service->followAssignee($object, 'jan');
	}//end testFollowAssigneeIsTheNotifyingAssignedFollow()

	/**
	 * A user's follows leave as portable arrays, in the order the mapper stored them; an empty uid holds none.
	 *
	 * @return void
	 */
	public function testFollowsOfAreTheUsersRowsAsPortableArrays(): void {
		$quiet = self::follow('alice', 'uuid-1', '3', '9');
		$quiet->setNotify(false);
		$this->mapper->expects($this->once())->method('findByUser')->with('alice')->willReturn([$quiet, self::follow('alice', 'uuid-2')]);

		$this->assertSame(
			[
				['objectUuid' => 'uuid-1', 'register' => '3', 'schema' => '9', 'notify' => false],
				['objectUuid' => 'uuid-2', 'register' => null, 'schema' => null, 'notify' => true],
			],
			$this->makeService()->followsOf('alice')
		);
		$this->assertSame([], $this->makeService()->followsOf(''));
	}//end testFollowsOfAreTheUsersRowsAsPortableArrays()

	/**
	 * Whether a user follows an object is whether the mapper finds the row.
	 *
	 * @return void
	 */
	public function testIsFollowingAsksTheMapperForTheRow(): void {
		$this->mapper->method('findOne')->with('alice', 'uuid-1')->willReturnOnConsecutiveCalls(new Watcher(), null);

		$service = $this->makeService();
		$this->assertTrue($service->isFollowing('alice', 'uuid-1'));
		$this->assertFalse($service->isFollowing('alice', 'uuid-1'));
	}//end testIsFollowingAsksTheMapperForTheRow()

	/**
	 * A restored follow is subscribed with its references and notify switch; a missing switch keeps the default.
	 *
	 * @return void
	 */
	public function testRestoreFollowSubscribesThePortableFollow(): void {
		$seen = [];
		$this->mapper->expects($this->exactly(2))->method('subscribe')->willReturnCallback(
			function (Watcher $follow, ?bool $notify) use (&$seen): Watcher {
				$seen[] = [$follow->getUserId(), $follow->getObjectUuid(), $follow->getRegister(), $follow->getSchema(), $notify];
				return $follow;
			}
		);

		$service = $this->makeService();
		$service->restoreFollow('carol', ['objectUuid' => 'uuid-1', 'register' => '3', 'schema' => '9', 'notify' => false]);
		$service->restoreFollow('carol', ['objectUuid' => 'uuid-2']);

		$this->assertSame([['carol', 'uuid-1', '3', '9', false], ['carol', 'uuid-2', null, null, null]], $seen);
	}//end testRestoreFollowSubscribesThePortableFollow()

	/**
	 * Forgetting a follow unsubscribes that user from that object.
	 *
	 * @return void
	 */
	public function testForgetFollowUnsubscribes(): void {
		$this->mapper->expects($this->once())->method('unsubscribe')->with('carol', 'uuid-1')->willReturn(true);

		$this->assertTrue($this->makeService()->forgetFollow('carol', 'uuid-1'));
	}//end testForgetFollowUnsubscribes()

	/**
	 * The dispatcher is handed only the follows that notify.
	 *
	 * @return void
	 */
	public function testWatcherUidsLeaveOutQuietFollowers(): void {
		$loud = new Watcher();
		$loud->setUserId('teamlead');
		$this->mapper->expects($this->once())
			->method('findNotifyingByObject')
			->with('uuid-case-1')
			->willReturn([$loud]);

		$this->assertSame(['teamlead'], $this->makeService()->watcherUids('uuid-case-1'));
	}//end testWatcherUidsLeaveOutQuietFollowers()

	/**
	 * An anonymous caller cannot follow anything.
	 *
	 * @return void
	 */
	public function testAnonymousCallerCannotWatch(): void {
		$this->mapper->expects($this->never())->method('subscribe');

		$this->expectException(NotAuthorizedException::class);
		$this->makeService(uid: null)->watch(new AddressedObject($this->makeObject()));
	}//end testAnonymousCallerCannotWatch()

	/**
	 * Unfollowing removes the caller's own row and nobody else's.
	 *
	 * @return void
	 */
	public function testUnwatchingRemovesTheCallersOwnRow(): void {
		$this->mapper->expects($this->once())
			->method('unsubscribe')
			->with('alice', 'uuid-case-1')
			->willReturn(true);

		$this->assertTrue($this->makeService()->unwatch($this->makeObject()));
	}//end testUnwatchingRemovesTheCallersOwnRow()

	/**
	 * A reader without `update` may not see who follows the object.
	 *
	 * @return void
	 */
	public function testListingRequiresUpdate(): void {
		$this->permissions->method('hasPermission')->willReturn(false);
		$this->mapper->expects($this->never())->method('findByObject');

		$this->expectException(NotAuthorizedException::class);
		$this->makeService()->listWatchers($this->makeObject());
	}//end testListingRequiresUpdate()

	/**
	 * An editor sees the list.
	 *
	 * @return void
	 */
	public function testAnEditorCanListTheWatchers(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->mapper->method('findByObject')->willReturn([new Watcher(), new Watcher()]);

		$this->assertCount(2, $this->makeService()->listWatchers($this->makeObject()));
	}//end testAnEditorCanListTheWatchers()

	/**
	 * Subscribing somebody else needs `manage`, and `update` is not enough.
	 *
	 * @return void
	 */
	public function testAddingAnotherUserRequiresManage(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->mapper->expects($this->never())->method('subscribe');

		$this->expectException(NotAuthorizedException::class);
		$this->makeService(uid: 'editor')->addWatcher(new AddressedObject($this->makeObject()), 'clerk');
	}//end testAddingAnotherUserRequiresManage()

	/**
	 * The object's owner may subscribe somebody else.
	 *
	 * @return void
	 */
	public function testTheOwnerCanAddAnotherUser(): void {
		$this->mapper->expects($this->once())
			->method('subscribe')
			->with(self::follow('clerk', 'uuid-case-1', null, null))
			->willReturn(new Watcher());

		$this->makeService(uid: 'owner')->addWatcher(new AddressedObject($this->makeObject()), 'clerk');
	}//end testTheOwnerCanAddAnotherUser()

	/**
	 * An administrator may subscribe somebody else without owning the object.
	 *
	 * @return void
	 */
	public function testAnAdministratorCanAddAnotherUser(): void {
		$this->mapper->expects($this->once())->method('subscribe')->willReturn(new Watcher());

		$this->makeService(uid: 'root', groups: ['admin'])->addWatcher(new AddressedObject($this->makeObject()), 'clerk');
	}//end testAnAdministratorCanAddAnotherUser()

	/**
	 * A watcher may always stop following, whatever the manage posture says.
	 *
	 * @return void
	 */
	public function testAWatcherCanAlwaysRemoveThemselves(): void {
		$this->mapper->expects($this->once())
			->method('unsubscribe')
			->with('clerk', 'uuid-case-1')
			->willReturn(true);

		$this->assertTrue($this->makeService(uid: 'clerk')->removeWatcher($this->makeObject(), 'clerk'));
	}//end testAWatcherCanAlwaysRemoveThemselves()

	/**
	 * Removing somebody else's subscription needs `manage`.
	 *
	 * @return void
	 */
	public function testRemovingAnotherUserRequiresManage(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->mapper->expects($this->never())->method('unsubscribe');

		$this->expectException(NotAuthorizedException::class);
		$this->makeService(uid: 'editor')->removeWatcher($this->makeObject(), 'clerk');
	}//end testRemovingAnotherUserRequiresManage()

	/**
	 * The follow marker costs ONE query however many objects are rendered.
	 *
	 * This is the assertion that keeps `@self.watching` off the N+1 path: if
	 * the memo is ever removed, a page of twenty objects quietly becomes twenty
	 * queries and nothing else in the suite notices.
	 *
	 * @return void
	 */
	public function testTheFollowMarkerIsLoadedOncePerRequest(): void {
		$this->mapper->expects($this->once())
			->method('notifyMapForUser')
			->willReturn(['uuid-case-1' => true, 'uuid-case-2' => false]);

		$service = $this->makeService();

		$this->assertTrue($service->isWatchedByCaller('uuid-case-1'));
		$this->assertTrue($service->isWatchedByCaller('uuid-case-2'));
		$this->assertFalse($service->isWatchedByCaller('uuid-case-3'));
		$this->assertTrue($service->notifyForCaller('uuid-case-1'));
		$this->assertFalse($service->notifyForCaller('uuid-case-2'));
		$this->assertNull($service->notifyForCaller('uuid-case-3'));
	}//end testTheFollowMarkerIsLoadedOncePerRequest()

	/**
	 * An anonymous reader follows nothing.
	 *
	 * @return void
	 */
	public function testAnAnonymousReaderFollowsNothing(): void {
		$this->mapper->expects($this->never())->method('notifyMapForUser');

		$this->assertFalse($this->makeService(uid: null)->isWatchedByCaller('uuid-case-1'));
	}//end testAnAnonymousReaderFollowsNothing()

	/**
	 * Deleting an object leaves no subscription behind.
	 *
	 * @return void
	 */
	public function testDeletingAnObjectRemovesItsWatchers(): void {
		$this->mapper->expects($this->once())
			->method('deleteByObject')
			->with('uuid-case-1')
			->willReturn(4);

		$this->assertSame(4, $this->makeService()->cleanupForObject('uuid-case-1'));
	}//end testDeletingAnObjectRemovesItsWatchers()

	/**
	 * The follower count is read from one grouped query, not one per object.
	 *
	 * @return void
	 */
	public function testTheFollowerCountIsLoadedOncePerRequest(): void {
		$this->mapper->expects($this->once())
			->method('countsByObject')
			->willReturn(['uuid-case-1' => 3]);
		$this->mapper->expects($this->never())->method('countsForObjects');

		$service = $this->makeService();

		$this->assertSame(3, $service->watcherCount('uuid-case-1'));
		$this->assertSame(0, $service->watcherCount('uuid-case-2'));
	}//end testTheFollowerCountIsLoadedOncePerRequest()

	/**
	 * An unsaved follow, built the way the mapper's callers build one.
	 */
	private static function follow(string $userId, string $objectUuid, ?string $register = null, ?string $schema = null): Watcher {
		$follow = new Watcher();
		$follow->setUserId($userId);
		$follow->setObjectUuid($objectUuid);
		$follow->setRegister($register);
		$follow->setSchema($schema);
		return $follow;
	}//end follow()

	/**
	 * The Core access port, answering "admitted unconditionally" with the real scope resolver.
	 *
	 * @return ObjectAccessInterface
	 */
	private function scopeAccess(): ObjectAccessInterface {
		$resolver = new ObjectScopeResolver();
		$access   = $this->createMock(ObjectAccessInterface::class);
		$access->method('admitsUnconditionally')->willReturnCallback(
			static fn (?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization = null): bool => $resolver->admitsUnconditionally(
				userId: $userId,
				userGroups: $userGroups,
				objectOwner: $objectOwner,
				authorization: $authorization
			)
		);

		return $access;
	}//end scopeAccess()
}//end class
