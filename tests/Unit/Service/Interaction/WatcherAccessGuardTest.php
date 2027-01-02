<?php

/**
 * Unit tests for the watcher permission postures.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Notifications\Db\WatcherMapper;
use OCA\OpenRegister\Service\Interaction\WatcherAccessGuard;
use OCA\OpenRegister\Service\Interaction\WatcherCaller;
use OCA\OpenRegister\Service\Interaction\WatcherStore;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each test names the consequence: refused, admitted, or hidden.
 */
class WatcherAccessGuardTest extends TestCase {

	/**
	 * The RBAC evaluator, mocked.
	 *
	 * @var PermissionCheckInterface
	 */
	private PermissionCheckInterface $permissions;

	/**
	 * The scope resolver, mocked.
	 *
	 * @var ObjectAccessInterface
	 */
	private ObjectAccessInterface $scope;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->permissions = $this->createMock(PermissionCheckInterface::class);
		$this->scope       = $this->createMock(ObjectAccessInterface::class);
	}//end setUp()

	/**
	 * A guard acting as the given user in the given groups.
	 *
	 * @param string|null        $uid    The calling uid, or null for anonymous.
	 * @param array<int, string> $groups The caller's groups.
	 * @param boolean            $schema Whether the object's schema can be read.
	 *
	 * @return WatcherAccessGuard
	 */
	private function guard(?string $uid = 'alice', array $groups = [], bool $schema = true): WatcherAccessGuard {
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
		if ($schema === true) {
			$schemaMapper->method('find')->willReturn(new Schema());
		} else {
			$schemaMapper->method('find')->willThrowException(new \RuntimeException('gone'));
		}

		return new WatcherAccessGuard(
			new WatcherStore($this->createMock(WatcherMapper::class), $schemaMapper, $this->createMock(LoggerInterface::class)),
			new WatcherCaller($session, $groupManager),
			$this->permissions,
			$this->scope
		);
	}//end guard()

	/**
	 * An object in schema 777 owned by `owner`.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid = 'uuid-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('777');
		$object->setOwner('owner');

		return $object;
	}//end object()

	/**
	 * An anonymous caller is refused; a signed-in one is named.
	 *
	 * @return void
	 */
	public function testRequireCallerRefusesAnonymousAndNamesTheUser(): void {
		$this->assertSame('alice', $this->guard('alice')->requireCaller());
		$this->assertNull($this->guard(null)->callerUid());
		$this->expectException(NotAuthorizedException::class);
		$this->guard(null)->requireCaller();
	}//end testRequireCallerRefusesAnonymousAndNamesTheUser()

	/**
	 * An object without a uuid cannot be watched.
	 *
	 * @return void
	 */
	public function testRequireUuidRefusesAnObjectWithoutUuid(): void {
		$this->assertSame('uuid-1', $this->guard()->requireUuid($this->object('uuid-1')));
		$this->expectException(NotAuthorizedException::class);
		$this->guard()->requireUuid($this->object(''));
	}//end testRequireUuidRefusesAnObjectWithoutUuid()

	/**
	 * The watcher list is visible only when RBAC grants update.
	 *
	 * @return void
	 */
	public function testMaySeeWatchersFollowsTheUpdatePermission(): void {
		$this->permissions->method('hasPermission')->willReturnOnConsecutiveCalls(true, false);

		$this->assertTrue($this->guard()->maySeeWatchers($this->object()));
		$this->assertFalse($this->guard()->maySeeWatchers($this->object()));
	}//end testMaySeeWatchersFollowsTheUpdatePermission()

	/**
	 * No readable schema hides the list, and a failing evaluator hides it too.
	 *
	 * @return void
	 */
	public function testMaySeeWatchersFailsClosed(): void {
		$this->assertFalse($this->guard('alice', [], false)->maySeeWatchers($this->object()));

		$this->permissions->method('hasPermission')->willThrowException(new \RuntimeException('boom'));
		$this->assertFalse($this->guard()->maySeeWatchers($this->object()));
	}//end testMaySeeWatchersFailsClosed()

	/**
	 * Listing is refused without update, and allowed with it.
	 *
	 * @return void
	 */
	public function testRequireUpdateRefusesWithoutUpdate(): void {
		$this->permissions->method('hasPermission')->willReturn(false);
		$this->expectException(NotAuthorizedException::class);
		$this->guard()->requireUpdate($this->object());
	}//end testRequireUpdateRefusesWithoutUpdate()

	/**
	 * With update the call returns without throwing.
	 *
	 * @return void
	 */
	public function testRequireUpdateAllowsWithUpdate(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->guard()->requireUpdate($this->object());
		$this->addToAssertionCount(1);
	}//end testRequireUpdateAllowsWithUpdate()

	/**
	 * Manage passes the caller's uid, groups and the object's owner to the resolver.
	 *
	 * @return void
	 */
	public function testRequireManageAsksTheResolverAboutTheCaller(): void {
		$this->scope->expects($this->once())
			->method('admitsUnconditionally')
			->with('alice', ['admin'], 'owner', [])
			->willReturn(true);

		$this->guard('alice', ['admin'])->requireManage($this->object());
		$this->addToAssertionCount(1);
	}//end testRequireManageAsksTheResolverAboutTheCaller()

	/**
	 * Someone who is neither owner nor administrator may not manage follows.
	 *
	 * @return void
	 */
	public function testRequireManageRefusesANonOwner(): void {
		$this->scope->method('admitsUnconditionally')->willReturn(false);
		$this->expectException(NotAuthorizedException::class);
		$this->guard('mallory')->requireManage($this->object());
	}//end testRequireManageRefusesANonOwner()

	/**
	 * An anonymous caller is asked about with no groups.
	 *
	 * @return void
	 */
	public function testRequireManageSendsNoGroupsForAnonymous(): void {
		$this->scope->expects($this->once())
			->method('admitsUnconditionally')
			->with(null, [], 'owner', [])
			->willReturn(false);

		$this->expectException(NotAuthorizedException::class);
		$this->guard(null)->requireManage($this->object());
	}//end testRequireManageSendsNoGroupsForAnonymous()
}//end class
