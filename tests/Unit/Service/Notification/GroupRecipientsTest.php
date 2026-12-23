<?php

/**
 * GroupRecipients: group and role expansion and the object ACL, read directly
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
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

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\GroupRecipients;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Expansion names a missing or unreadable group instead of skipping it silently.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class GroupRecipientsTest extends TestCase {

	private IGroupManager&MockObject $groupManager;

	private GroupRecipients $groups;

	protected function setUp(): void {
		parent::setUp();
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->groups       = new GroupRecipients(groupManager: $this->groupManager, logger: new NullLogger());
	}//end setUp()

	/**
	 * A group with the given members.
	 *
	 * @param array<int, string> $uids The member uids.
	 *
	 * @return IGroup
	 */
	private function groupWith(array $uids): IGroup {
		$users = [];
		foreach ($uids as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($users);

		return $group;
	}//end groupWith()

	/**
	 * Members come back per group, absent groups are reported with their kind, junk ids are skipped.
	 *
	 * @return void
	 */
	public function testExpandReportsAbsentGroupsAndSkipsJunk(): void {
		$this->groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => ($gid === 'team' ? $this->groupWith(['anna', 'bram']) : null)
		);

		$result = $this->groups->expandGroups(gids: ['team', 'gone', '', 7], kind: 'role');

		$this->assertSame(['anna', 'bram'], $result['uids']);
		$this->assertSame([['kind' => 'role', 'id' => 'gone', 'reason' => 'group-not-found']], $result['unresolved']);
	}//end testExpandReportsAbsentGroupsAndSkipsJunk()

	/**
	 * A failing lookup is reported as such, not as a missing group.
	 *
	 * @return void
	 */
	public function testFailingLookupIsReported(): void {
		$this->groupManager->method('get')->willThrowException(new \RuntimeException('down'));

		$result = $this->groups->expandGroups(gids: ['team'], kind: 'groups');

		$this->assertSame([], $result['uids']);
		$this->assertSame('group-lookup-failed', $result['unresolved'][0]['reason']);
	}//end testFailingLookupIsReported()

	/**
	 * Group existence: empty id is no, a throwing manager is no.
	 *
	 * @return void
	 */
	public function testGroupExists(): void {
		$this->assertFalse($this->groups->groupExists(gid: ''));

		$this->groupManager->method('groupExists')->willReturnOnConsecutiveCalls(true, $this->throwException(new \RuntimeException('x')));
		$this->assertTrue($this->groups->groupExists(gid: 'team'));
		$this->assertFalse($this->groups->groupExists(gid: 'team'));
	}//end testGroupExists()

	/**
	 * Manage gives the owner only; read adds the members of the ACL groups.
	 *
	 * @return void
	 */
	public function testObjectAclManageAndRead(): void {
		$this->groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => ($gid === 'team' ? $this->groupWith(['anna']) : null)
		);
		$object = new ObjectEntity();
		$object->setOwner('olga');
		$object->setGroups(['team', 'gone', '']);

		$this->assertSame(['olga'], $this->groups->resolveObjectAclRecipients(object: $object, permission: 'manage'));
		$this->assertSame(['olga', 'anna'], $this->groups->resolveObjectAclRecipients(object: $object, permission: 'read'));
	}//end testObjectAclManageAndRead()
}//end class
