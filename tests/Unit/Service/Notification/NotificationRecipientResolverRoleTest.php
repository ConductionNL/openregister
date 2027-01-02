<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the `role` recipient kind and the report of what did not resolve.
 *
 * A group that no longer exists resolves to nobody, and so does a group that is
 * simply empty. Those look identical in a uid list, and only one of them is a
 * fault; the diagnostics are what separate them.
 */
class NotificationRecipientResolverRoleTest extends TestCase {
	private IUserManager&MockObject $userManager;
	private IGroupManager&MockObject $groupManager;
	private LoggerInterface&MockObject $logger;
	private NotificationRecipientResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->resolver = new NotificationRecipientResolver(
			$this->userManager,
			$this->groupManager,
			$this->logger
		);
	}

	/**
	 * Build a group whose members are these uids.
	 *
	 * @param array<int, string> $uids The members.
	 *
	 * @return IGroup&MockObject The group.
	 */
	private function groupWith(array $uids): IGroup&MockObject {
		$users = [];
		foreach ($uids as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($users);

		return $group;
	}

	/**
	 * A role resolves through the schema's assignment to that role's groups.
	 */
	public function testARoleResolvesToTheGroupsItIsAssigned(): void {
		$this->groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => ($gid === 'behandelaars' ? $this->groupWith(['anna', 'bram']) : null)
		);

		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'role', 'role' => 'behandelaar']],
			source: new RecipientSource(data: [], object: null, context: [], scope: new \OCA\OpenRegister\Notifications\Service\Notification\RecipientScope(roleGroups: ['behandelaar' => ['behandelaars']]))
		);

		$this->assertSame(['anna', 'bram'], $uids);
	}

	/**
	 * Members are read at dispatch, so somebody added to the group after the
	 * rule was written is reached by it.
	 */
	public function testANewColleagueIsReached(): void {
		$members = ['anna'];
		$this->groupManager->method('get')->willReturnCallback(
			function (string $gid) use (&$members): ?IGroup {
				return ($gid === 'behandelaars' ? $this->groupWith($members) : null);
			}
		);

		$before = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'role', 'role' => 'behandelaar']],
			source: new RecipientSource(data: [], object: null, context: [], scope: new \OCA\OpenRegister\Notifications\Service\Notification\RecipientScope(roleGroups: ['behandelaar' => ['behandelaars']]))
		);
		$members[] = 'chris';
		$after = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'role', 'role' => 'behandelaar']],
			source: new RecipientSource(data: [], object: null, context: [], scope: new \OCA\OpenRegister\Notifications\Service\Notification\RecipientScope(roleGroups: ['behandelaar' => ['behandelaars']]))
		);

		$this->assertSame(['anna'], $before);
		$this->assertSame(['anna', 'chris'], $after);
	}

	/**
	 * A role the schema does not assign is reported, not silently skipped.
	 */
	public function testAnUnassignedRoleIsReported(): void {
		$resolved = $this->resolver->resolveFromSource(
			recipientsSpec: [['kind' => 'role', 'role' => 'toezichthouder']],
			source: new RecipientSource(
				data: [],
				object: null,
				context: [],
				scope: new \OCA\OpenRegister\Notifications\Service\Notification\RecipientScope(roleGroups: ['behandelaar' => ['behandelaars']])
			)
		);

		$this->assertSame([], $resolved['uids']);
		$this->assertCount(1, $resolved['unresolved']);
		$this->assertSame('role', $resolved['unresolved'][0]['kind']);
		$this->assertSame('toezichthouder', $resolved['unresolved'][0]['id']);
		$this->assertSame('role-not-assigned', $resolved['unresolved'][0]['reason']);
	}

	/**
	 * A group that no longer exists is reported, naming the group.
	 */
	public function testAVanishedGroupIsReported(): void {
		$this->groupManager->method('get')->willReturn(null);

		$resolved = $this->resolver->resolveFromSource(
			recipientsSpec: [['kind' => 'groups', 'groups' => ['opgeheven-team']]],
			source: new RecipientSource(data: [], object: null, context: [])
		);

		$this->assertSame([], $resolved['uids']);
		$this->assertCount(1, $resolved['unresolved']);
		$this->assertSame('opgeheven-team', $resolved['unresolved'][0]['id']);
		$this->assertSame('group-not-found', $resolved['unresolved'][0]['reason']);
	}

	/**
	 * A real group with no members is NOT a fault. Without this the report
	 * would flag every quiet team, which is how a fault list stops being read.
	 */
	public function testAnEmptyGroupIsNotAFault(): void {
		$this->groupManager->method('get')->willReturn($this->groupWith([]));

		$resolved = $this->resolver->resolveFromSource(
			recipientsSpec: [['kind' => 'groups', 'groups' => ['stil-team']]],
			source: new RecipientSource(data: [], object: null, context: [])
		);

		$this->assertSame([], $resolved['uids']);
		$this->assertSame([], $resolved['unresolved']);
	}

	/**
	 * A group lookup that throws is reported as a fault of its own, distinct
	 * from a group that is definitively absent.
	 */
	public function testAFailingGroupLookupIsReportedSeparately(): void {
		$this->groupManager->method('get')->willThrowException(new \RuntimeException('LDAP is down'));

		$resolved = $this->resolver->resolveFromSource(
			recipientsSpec: [['kind' => 'groups', 'groups' => ['behandelaars']]],
			source: new RecipientSource(data: [], object: null, context: [])
		);

		$this->assertSame('group-lookup-failed', $resolved['unresolved'][0]['reason']);
	}

	/**
	 * A group that exists but whose members cannot be read is the same lookup fault, and is logged.
	 */
	public function testAGroupWhoseMembersCannotBeReadIsALookupFault(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willThrowException(new \RuntimeException('LDAP timeout'));
		$this->groupManager->method('get')->willReturn($group);
		$this->logger->expects($this->once())->method('warning')
			->with('[NotificationRecipientResolver] group "behandelaars" member read failed: LDAP timeout');

		$resolved = $this->resolver->resolveFromSource(
			recipientsSpec: [['kind' => 'groups', 'groups' => ['behandelaars']]],
			source: new RecipientSource(data: [], object: null, context: [])
		);

		$this->assertSame([], $resolved['uids']);
		$this->assertSame('group-lookup-failed', $resolved['unresolved'][0]['reason']);
	}

	/**
	 * The object's ACL reaches its owner and the members of its groups; a vanished group is skipped.
	 */
	public function testTheObjectAclReachesTheOwnerAndTheGroupMembers(): void {
		$this->groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => ($gid === 'behandelaars' ? $this->groupWith(['bram']) : null)
		);

		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'object-acl']],
			source: new RecipientSource(data: [], object: $this->objectOwnedBy(owner: 'anna', groups: ['opgeheven-team', 'behandelaars']), context: [])
		);

		$this->assertSame(['anna', 'bram'], $uids);
	}

	/**
	 * When an ACL group cannot be read, the recipients gathered so far are kept and the failure is logged.
	 */
	public function testAFailingAclGroupReadKeepsWhatWasGathered(): void {
		$this->groupManager->method('get')->willThrowException(new \RuntimeException('LDAP is down'));
		$this->logger->expects($this->once())->method('warning')
			->with('[NotificationRecipientResolver] object-acl read resolution failed: LDAP is down');

		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'object-acl']],
			source: new RecipientSource(data: [], object: $this->objectOwnedBy(owner: 'anna', groups: ['behandelaars']), context: [])
		);

		$this->assertSame(['anna'], $uids);
	}

	/**
	 * An object with an owner and ACL groups.
	 *
	 * @param string             $owner  The owner uid.
	 * @param array<int, string> $groups The ACL group ids.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity The object.
	 */
	private function objectOwnedBy(string $owner, array $groups): \OCA\OpenRegister\Db\ObjectEntity {
		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setUuid('9b0c2f1e-0000-4000-8000-00000000acl1');
		$object->setOwner($owner);
		$object->setGroups($groups);

		return $object;
	}

	/**
	 * The plain resolve() still answers only uids, so every existing caller is
	 * unaffected by the diagnostics.
	 */
	public function testResolveStillAnswersOnlyUids(): void {
		$this->groupManager->method('get')->willReturn($this->groupWith(['anna']));

		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'groups', 'groups' => ['behandelaars']]],
			source: new RecipientSource(data: [], object: null, context: [])
		);

		$this->assertSame(['anna'], $uids);
	}
}
