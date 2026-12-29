<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Files\Service\NoteMetadata;
use OCA\OpenRegister\Files\Service\NotePoster;
use OCA\OpenRegister\Files\Service\NoteReplies;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A new note is stored from its draft and announced after the save.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NotePosterTest extends TestCase {

	private ICommentsManager&MockObject $manager;

	private IEventDispatcher&MockObject $events;

	private IComment&MockObject $comment;

	/** @var array<string, mixed>|null */
	private ?array $meta = null;

	private NotePoster $poster;

	protected function setUp(): void {
		parent::setUp();
		$this->manager = $this->createMock(ICommentsManager::class);
		$this->events  = $this->createMock(IEventDispatcher::class);
		$this->comment = $this->createMock(IComment::class);
		$this->comment->method('getId')->willReturn('42');
		$this->comment->method('getMetaData')->willReturnCallback(fn (): ?array => $this->meta);
		$this->comment->method('setMetaData')->willReturnCallback(function (?array $meta): IComment {
			$this->meta = $meta;
			return $this->comment;
		});
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => $value === 'public' ? 'public' : 'internal');
		$this->poster = new NotePoster(
			commentsManager: $this->manager,
			timeline: new NoteTimeline(visibility: $visibility, events: $this->events),
			metadata: new NoteMetadata(visibility: $visibility),
			replies: new NoteReplies(commentsManager: $this->manager, visibility: $visibility)
		);
	}//end setUp()

	public function testADraftIsStoredUnderTheAuthorAndAnnouncedAfterTheSave(): void {
		$order = [];
		$this->manager->expects($this->once())->method('create')->with('users', 'alice', 'openregister', 'obj-1')->willReturn($this->comment);
		$this->comment->expects($this->once())->method('setMessage')->with('Hello');
		$this->manager->expects($this->once())->method('save')->willReturnCallback(function () use (&$order): bool {
			$order[] = 'save';
			return true;
		});
		$this->events->expects($this->once())->method('dispatchTyped')->willReturnCallback(function (ObjectNoteAddedEvent $event) use (&$order): void {
			$order[] = 'announce';
			$this->assertSame('obj-1', $event->getObjectUuid());
			$this->assertSame('42', $event->getNoteId());
			$this->assertSame('users', $event->getActorType());
			$this->assertSame('public', $event->getVisibility());
		});

		$stored = $this->poster->post(draft: new NoteDraft(objectUuid: 'obj-1', message: 'Hello', visibility: 'public'), author: new NoteAuthor(type: ' users ', id: 'alice'));

		$this->assertSame($this->comment, $stored);
		$this->assertSame(['save', 'announce'], $order);
		$this->assertSame('public', $this->meta['visibility']);
	}//end testADraftIsStoredUnderTheAuthorAndAnnouncedAfterTheSave()

	public function testANoteWithoutAnActorIsRefusedBeforeAnythingIsStored(): void {
		$this->manager->expects($this->never())->method('create');
		$this->events->expects($this->never())->method('dispatchTyped');

		$this->expectExceptionMessage('A note needs an actor');
		$this->poster->post(draft: new NoteDraft(objectUuid: 'obj-1', message: 'Hello'), author: new NoteAuthor(type: 'users', id: ' '));
	}//end testANoteWithoutAnActorIsRefusedBeforeAnythingIsStored()

	public function testAPublicNoteForNamedGroupsIsRefused(): void {
		$this->manager->method('create')->willReturn($this->comment);
		$this->manager->expects($this->never())->method('save');

		$this->expectException(\InvalidArgumentException::class);
		$this->poster->post(
			draft: new NoteDraft(objectUuid: 'obj-1', message: 'Hello', visibility: 'public', audienceGroups: ['board']),
			author: new NoteAuthor(type: 'users', id: 'alice')
		);
	}//end testAPublicNoteForNamedGroupsIsRefused()
}//end class
