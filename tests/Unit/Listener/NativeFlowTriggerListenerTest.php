<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\NativeFlowTriggerListener;
use OCA\OpenRegister\Service\Flow\FlowTriggerService;
use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAssignedEvent;
use OCP\SystemTag\TagUnassignedEvent;
use OCP\User\Events\UserCreatedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NativeFlowTriggerListenerTest extends TestCase {
	private FlowTriggerService&MockObject $triggers;

	private NativeFlowTriggerListener $listener;

	protected function setUp(): void {
		$this->triggers = $this->createMock(FlowTriggerService::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$this->listener = new NativeFlowTriggerListener($this->triggers, $session, $this->createMock(\OCP\SystemTag\ISystemTagManager::class));
	}

	private function node(): Node {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(42);
		$node->method('getPath')->willReturn('/admin/files/report.pdf');
		$node->method('getName')->willReturn('report.pdf');
		$node->method('getMimetype')->willReturn('application/pdf');
		return $node;
	}

	/**
	 * A created file queues a run carrying its id, path, name and mimetype.
	 *
	 * @spec openspec/specs/flow-native-triggers/spec.md#scenario-a-file-event-fires-with-its-payload
	 *
	 * @return void
	 */
	public function testAFileCreationFiresWithItsPayload(): void {
		$this->triggers->expects($this->once())->method('fire')
			->with(
				'file.created',
				[],
				null,
				['payload' => ['fileId' => 42, 'path' => '/admin/files/report.pdf', 'name' => 'report.pdf', 'mimetype' => 'application/pdf']]
			)
			->willReturn(1);

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($this->node());

		$this->listener->handle($event);
	}

	public function testAFileDeletionFiresTheDeletedTrigger(): void {
		$this->triggers->expects($this->once())->method('fire')
			->with('file.deleted', [], null, $this->anything())
			->willReturn(1);

		$event = $this->createMock(NodeDeletedEvent::class);
		$event->method('getNode')->willReturn($this->node());

		$this->listener->handle($event);
	}

	public function testAUserCreationFiresWithTheUid(): void {
		$this->triggers->expects($this->once())->method('fire')
			->with('user.created', [], null, ['payload' => ['uid' => 'alice']])
			->willReturn(1);

		$event = $this->createMock(UserCreatedEvent::class);
		$event->method('getUid')->willReturn('alice');

		$this->listener->handle($event);
	}

	public function testAFileEventCarriesNoObjectSubject(): void {
		// The subject is empty — a file is not an OpenRegister object — so the
		// flow matches on the trigger id alone.
		$this->triggers->expects($this->once())->method('fire')
			->with($this->anything(), [], $this->anything(), $this->anything())
			->willReturn(0);

		$event = $this->createMock(NodeCreatedEvent::class);
		$event->method('getNode')->willReturn($this->node());
		$this->listener->handle($event);
	}

	/**
	 * A share creation fires `share.created` once with the share's node, type, recipient and path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#scenario-a-share-event-fires-with-its-payload
	 */
	public function testAShareCreationFiresWithItsPayload(): void {
		$node = $this->createMock(Node::class);
		$node->method('getPath')->willReturn('/admin/files/shared.txt');

		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('7');
		$share->method('getNodeId')->willReturn(99);
		$share->method('getShareType')->willReturn(0);
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getNode')->willReturn($node);

		$this->triggers->expects($this->once())->method('fire')
			->with(
				'share.created',
				[],
				null,
				['payload' => ['shareId' => '7', 'nodeId' => 99, 'shareType' => 0, 'sharedWith' => 'bob', 'path' => '/admin/files/shared.txt']]
			)
			->willReturn(1);

		$event = $this->createMock(ShareCreatedEvent::class);
		$event->method('getShare')->willReturn($share);
		$this->listener->handle($event);
	}

	/**
	 * A tag assignment queues a run carrying the object type, the object ids
	 * and every assigned tag with its name.
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#scenario-a-tag-assignment-fires-with-the-object-and-tags
	 */
	public function testATagAssignmentFiresWithTheObjectAndTags(): void {
		$listener = $this->listenerWithTags(['3' => 'urgent', '5' => 'reviewed']);

		$this->triggers->expects($this->once())->method('fire')
			->with(
				'tag.assigned',
				[],
				null,
				['payload' => [
					'objectType' => 'files',
					'objectIds' => ['42', '43'],
					'tags' => [['id' => '3', 'name' => 'urgent'], ['id' => '5', 'name' => 'reviewed']],
				]]
			)
			->willReturn(1);

		$listener->handle(new TagAssignedEvent('files', ['42', '43'], [3, 5]));
	}

	/**
	 * A tag removal fires the unassigned trigger, and a tag deleted before the
	 * run keeps its id with a null name.
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#requirement-flows-fire-on-native-share-and-tag-events-req-st-001
	 */
	public function testATagRemovalFiresTheUnassignedTriggerAndKeepsAnUnknownTag(): void {
		$listener = $this->listenerWithTags(['3' => 'urgent']);

		$this->triggers->expects($this->once())->method('fire')
			->with(
				'tag.unassigned',
				[],
				null,
				['payload' => [
					'objectType' => 'files',
					'objectIds' => ['42'],
					'tags' => [['id' => '3', 'name' => 'urgent'], ['id' => '9', 'name' => null]],
				]]
			)
			->willReturn(1);

		$listener->handle(new TagUnassignedEvent('files', ['42'], [3, 9]));
	}

	/**
	 * A tag manager that cannot read the tags still lets the run fire, with
	 * every tag named null.
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#requirement-flows-fire-on-native-share-and-tag-events-req-st-001
	 */
	public function testAnUnreadableTagManagerStillFiresWithUnnamedTags(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$tagManager = $this->createMock(ISystemTagManager::class);
		$tagManager->method('getTagsByIds')->willThrowException(new \RuntimeException('tag store down'));
		$listener = new NativeFlowTriggerListener($this->triggers, $session, $tagManager);

		$this->triggers->expects($this->once())->method('fire')
			->with('tag.assigned', [], null, ['payload' => ['objectType' => 'files', 'objectIds' => ['42'], 'tags' => [['id' => '3', 'name' => null]]]])
			->willReturn(1);

		$listener->handle(new TagAssignedEvent('files', ['42'], [3]));
	}

	/**
	 * A listener whose tag manager knows these tags by id.
	 *
	 * @param array<string, string> $names Tag names by tag id.
	 *
	 * @return NativeFlowTriggerListener The listener.
	 */
	private function listenerWithTags(array $names): NativeFlowTriggerListener {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$tags = [];
		foreach ($names as $id => $name) {
			$tag = $this->createMock(ISystemTag::class);
			$tag->method('getId')->willReturn((string) $id);
			$tag->method('getName')->willReturn($name);
			$tags[(string) $id] = $tag;
		}

		$tagManager = $this->createMock(ISystemTagManager::class);
		$tagManager->method('getTagsByIds')->willReturn($tags);

		return new NativeFlowTriggerListener($this->triggers, $session, $tagManager);
	}

	public function testAnUnrelatedEventFiresNothing(): void {
		$this->triggers->expects($this->never())->method('fire');
		$this->listener->handle(new class extends Event {});
	}

	public function testTheActingUserIsAttributed(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$listener = new NativeFlowTriggerListener($this->triggers, $session, $this->createMock(\OCP\SystemTag\ISystemTagManager::class));

		$this->triggers->expects($this->once())->method('fire')
			->with('user.created', [], 'bob', $this->anything())
			->willReturn(1);

		$event = $this->createMock(UserCreatedEvent::class);
		$event->method('getUid')->willReturn('carol');
		$listener->handle($event);
	}
}
