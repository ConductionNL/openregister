<?php

/**
 * Tests for the describers of native flow trigger events.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\EventPayloadReader;
use OCA\OpenRegister\Listener\NativeFlowEventDescriber;
use OCA\OpenRegister\Listener\NativeShareTagDescriber;
use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Node;
use OCP\IUser;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAssignedEvent;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each native event becomes its trigger id and payload; others become nothing.
 */
final class NativeFlowEventDescriberTest extends TestCase {

	/**
	 * An unreadable field is left out; the others are kept.
	 *
	 * @return void
	 */
	public function testReadEachSkipsUnreadableFields(): void {
		$payload = (new EventPayloadReader())->readEach(
			readers: [
				'a' => static fn (): int => 1,
				'b' => static function (): never {
					throw new RuntimeException('gone');
				},
				'c' => static fn (): string => 'x',
			]
		);
		$this->assertSame(['a' => 1, 'c' => 'x'], $payload);
	}//end testReadEachSkipsUnreadableFields()

	/**
	 * A created file becomes `file.created` with its fields.
	 *
	 * @return void
	 */
	public function testFileCreated(): void {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(7);
		$node->method('getPath')->willReturn('/admin/files/a.txt');
		$node->method('getName')->willReturn('a.txt');
		$node->method('getMimetype')->willThrowException(new RuntimeException('mid-delete'));
		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($node);

		$described = (new NativeFlowEventDescriber(tagManager: $this->createMock(ISystemTagManager::class)))->describe(event: $event);
		$this->assertSame(['file.created', ['fileId' => 7, 'path' => '/admin/files/a.txt', 'name' => 'a.txt']], $described);
	}//end testFileCreated()

	/**
	 * An event no flow fires on is described as nothing.
	 *
	 * @return void
	 */
	public function testOtherEvent(): void {
		$described = (new NativeFlowEventDescriber(tagManager: $this->createMock(ISystemTagManager::class)))->describe(event: new Event());
		$this->assertSame([null, []], $described);
	}//end testOtherEvent()

	/**
	 * A deleted user becomes `user.deleted` with the user's uid.
	 *
	 * @return void
	 */
	public function testUserDeleted(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$event = $this->createMock(UserDeletedEvent::class);
		$event->method('getUser')->willReturn($user);

		$described = (new NativeFlowEventDescriber(tagManager: $this->createMock(ISystemTagManager::class)))->describe(event: $event);
		$this->assertSame(['user.deleted', ['uid' => 'alice']], $described);
	}//end testUserDeleted()

	/**
	 * A created share becomes `share.created` with its fields; an unreadable
	 * node path is left out of the payload.
	 *
	 * @return void
	 */
	public function testShareCreated(): void {
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('12');
		$share->method('getNodeId')->willReturn(34);
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getNode')->willThrowException(new RuntimeException('node gone'));
		$event = $this->createMock(ShareCreatedEvent::class);
		$event->method('getShare')->willReturn($share);

		$described = (new NativeFlowEventDescriber(tagManager: $this->createMock(ISystemTagManager::class)))->describe(event: $event);
		$this->assertSame(
			['share.created', ['shareId' => '12', 'nodeId' => 34, 'shareType' => IShare::TYPE_USER, 'sharedWith' => 'bob']],
			$described
		);
	}//end testShareCreated()

	/**
	 * A tag assignment carries the tag names; an unknown tag has no name.
	 *
	 * @return void
	 */
	public function testTagAssigned(): void {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn('3');
		$tag->method('getName')->willReturn('urgent');
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getTagsByIds')->willReturn(['3' => $tag]);
		$event = $this->createMock(TagAssignedEvent::class);
		$event->method('getTags')->willReturn([3, 4]);

		$described = (new NativeShareTagDescriber(tagManager: $manager, reader: new EventPayloadReader()))->describeTag(event: $event);
		$this->assertNotNull($described);
		$this->assertSame('tag.assigned', $described[0]);
		$this->assertSame([['id' => '3', 'name' => 'urgent'], ['id' => '4', 'name' => null]], $described[1]['tags']);
		$this->assertNull((new NativeShareTagDescriber(tagManager: $manager, reader: new EventPayloadReader()))->describeShare(event: new Event()));
	}//end testTagAssigned()
}//end class
