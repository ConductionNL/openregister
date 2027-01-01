<?php

/**
 * NotificationRecipientResolver: an object ACL with no owner and no group list,
 * and a referrers lookup the container cannot build.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Edges of the object-acl and referrers recipient kinds.
 */
final class NotificationRecipientResolverAclEdgesTest extends TestCase {

	public function testAnObjectWithoutOwnerOrGroupsReachesNobody(): void {
		$intruder = $this->createMock(IUser::class);
		$intruder->method('getUID')->willReturn('intruder');
		$anyGroup = $this->createMock(IGroup::class);
		$anyGroup->method('getUsers')->willReturn([$intruder]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn($anyGroup);

		$resolved = $this->resolver($groups)->resolveFromSource([['kind' => 'object-acl']], $this->source(new ObjectEntity()));

		$this->assertSame([], $resolved['uids']);
	}

	public function testTheOwnerAndTheAclGroupsMembersAreReached(): void {
		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('bob');
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$member]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnMap([['behandelaars', $group], ['gone', null]]);

		$object = new ObjectEntity();
		$object->setOwner('alice');
		$object->setGroups(['behandelaars', 'gone']);

		$resolved = $this->resolver($groups)->resolveFromSource([['kind' => 'object-acl']], $this->source($object));

		$this->assertSame(['alice', 'bob'], $resolved['uids']);
	}

	public function testAReferrersLookupTheContainerCannotBuildReachesNobodyAndSaysSo(): void {
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));
		$resolver = $this->resolver($this->createMock(IGroupManager::class), $container);

		$resolved = $resolver->resolveFromSource(
			[['kind' => 'referrers', 'register' => 'r', 'schema' => 'usage', 'property' => 'module', 'recipients' => []]],
			$this->source(new ObjectEntity())
		);

		$this->assertSame([], $resolved['uids']);
		$this->assertSame([['kind' => 'referrers', 'id' => 'usage', 'reason' => 'referrers lookup unavailable']], $resolved['unresolved']);
	}

	private function resolver(IGroupManager $groups, ?IServerContainer $container = null): NotificationRecipientResolver {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturn(true);

		return new NotificationRecipientResolver(userManager: $users, groupManager: $groups, logger: new NullLogger(), serverContainer: $container);
	}

	private function source(ObjectEntity $object): RecipientSource {
		return new RecipientSource(data: [], object: $object, context: [], roleGroups: []);
	}
}
