<?php

/**
 * The recipients a rule reads from the triggering object and the server container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationObjectRecipients;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Watchers, object ACL and a missing object, each answered as the resolver did.
 */
class NotificationObjectRecipientsTest extends TestCase {
	private function recipients(?IGroupManager $groups = null, ?IServerContainer $container = null): NotificationObjectRecipients {
		return (new NotificationObjectRecipients(
			groupManager: ($groups ?? $this->createMock(IGroupManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		))->usingContainer(container: $container);
	}

	public function testNoObjectAddressesNobody(): void {
		$recipients = $this->recipients();

		$this->assertSame([], $recipients->resolveWatcherEntry(object: null));
		$this->assertSame([], $recipients->resolveObjectAclEntry(entry: ['permission' => 'read'], object: null));
	}

	public function testWatchersWithoutAContainerAreNobody(): void {
		$this->assertSame([], $this->recipients()->resolveWatcherEntry(object: new ObjectEntity()));
	}

	public function testManageAclIsTheOwnerOnly(): void {
		$object = new ObjectEntity();
		$object->setOwner('alice');
		$object->setGroups(['staff']);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$this->assertSame(['alice'], $this->recipients($groups)->resolveObjectAclEntry(entry: ['permission' => 'manage'], object: $object));
	}

	public function testReadAclAddsTheMembersOfTheObjectGroups(): void {
		$object = new ObjectEntity();
		$object->setOwner('alice');
		$object->setGroups(['staff', '', 'gone']);

		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('bob');
		$staff = $this->createMock(IGroup::class);
		$staff->method('getUsers')->willReturn([$member]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(static fn (string $gid): ?IGroup => ($gid === 'staff' ? $staff : null));

		$this->assertSame(['alice', 'bob'], $this->recipients($groups)->resolveObjectAclEntry(entry: ['permission' => 'read'], object: $object));
	}
}
