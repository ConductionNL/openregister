<?php

/**
 * Unit tests for NativeFileUserEvents, NativeShareTagEvents and NativePayloadFields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\NativeFileUserEvents;
use OCA\OpenRegister\Listener\NativePayloadFields;
use OCA\OpenRegister\Listener\NativeShareTagEvents;
use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Node;
use OCP\IUser;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagUnassignedEvent;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Listener\NativeFileUserEvents
 * @covers \OCA\OpenRegister\Listener\NativeShareTagEvents
 * @covers \OCA\OpenRegister\Listener\NativePayloadFields
 */
final class NativeEventDescribersTest extends TestCase {

	/**
	 * A readable field is kept and a field whose reader throws is left out.
	 *
	 * @return void
	 */
	public function testPayloadFieldsLeaveOutWhatCannotBeRead(): void {
		$fields = NativePayloadFields::read(
			readers: [
				'kept' => static fn (): string => 'yes',
				'lost' => static function (): string {
					throw new RuntimeException('gone');
				},
			]
		);

		self::assertSame(['kept' => 'yes'], $fields);
	}//end testPayloadFieldsLeaveOutWhatCannotBeRead()

	/**
	 * A deleted file is described as file.deleted with what of the node could be read.
	 *
	 * @return void
	 */
	public function testADeletedFileIsDescribed(): void {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(7);
		$node->method('getPath')->willReturn('/admin/files/a.txt');
		$node->method('getName')->willReturn('a.txt');
		$node->method('getMimetype')->willThrowException(new RuntimeException('mid-delete'));
		$event = $this->createMock(NodeDeletedEvent::class);
		$event->method('getNode')->willReturn($node);

		self::assertSame(
			['file.deleted', ['fileId' => 7, 'path' => '/admin/files/a.txt', 'name' => 'a.txt']],
			(new NativeFileUserEvents())->describe(event: $event)
		);
	}//end testADeletedFileIsDescribed()

	/**
	 * A deleted user is described by uid; any other event is not a file or user event.
	 *
	 * @return void
	 */
	public function testADeletedUserIsDescribedAndOtherEventsAreNot(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$event = $this->createMock(UserDeletedEvent::class);
		$event->method('getUser')->willReturn($user);

		$describer = new NativeFileUserEvents();

		self::assertSame(['user.deleted', ['uid' => 'sanne']], $describer->describe(event: $event));
		self::assertNull($describer->describe(event: new Event()));
	}//end testADeletedUserIsDescribedAndOtherEventsAreNot()

	/**
	 * A created share is described with its fields.
	 *
	 * @return void
	 */
	public function testACreatedShareIsDescribed(): void {
		$shared = $this->createMock(Node::class);
		$shared->method('getPath')->willReturn('/admin/files/doc');
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('12');
		$share->method('getNodeId')->willReturn(34);
		$share->method('getShareType')->willReturn(0);
		$share->method('getSharedWith')->willReturn('bert');
		$share->method('getNode')->willReturn($shared);
		$event = $this->createMock(ShareCreatedEvent::class);
		$event->method('getShare')->willReturn($share);

		$describer = new NativeShareTagEvents(tagManager: $this->createMock(ISystemTagManager::class));

		self::assertSame(
			['share.created', ['shareId' => '12', 'nodeId' => 34, 'shareType' => 0, 'sharedWith' => 'bert', 'path' => '/admin/files/doc']],
			$describer->describe(event: $event)
		);
	}//end testACreatedShareIsDescribed()

	/**
	 * An unassigned tag is described with its names; a tag that no longer exists keeps its id with a null name.
	 *
	 * @return void
	 */
	public function testAnUnassignedTagIsDescribedWithItsNames(): void {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn('3');
		$tag->method('getName')->willReturn('urgent');
		$tags = $this->createMock(ISystemTagManager::class);
		$tags->method('getTagsByIds')->willReturn([$tag]);
		$event = $this->createMock(TagUnassignedEvent::class);
		$event->method('getObjectType')->willReturn('files');
		$event->method('getObjectIds')->willReturn(['99']);
		$event->method('getTags')->willReturn([3, 4]);

		$describer = new NativeShareTagEvents(tagManager: $tags);

		self::assertSame(
			['tag.unassigned', ['objectType' => 'files', 'objectIds' => ['99'], 'tags' => [['id' => '3', 'name' => 'urgent'], ['id' => '4', 'name' => null]]]],
			$describer->describe(event: $event)
		);
		self::assertNull($describer->describe(event: new Event()));
	}//end testAnUnassignedTagIsDescribedWithItsNames()
}//end class
