<?php

/**
 * A deleted or sync-rewritten note is announced as ObjectNoteChangedEvent, after the change is stored.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceBuilder;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Notifications\Service\ObjectTimeline;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityPlatform;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class NoteServiceNoteChangedEventTest extends TestCase {

	private ICommentsManager&MockObject $comments;

	private IComment&MockObject $comment;

	/**
	 * Calls in order: the store, then each dispatch.
	 *
	 * @var list<string>
	 */
	private array $order = [];

	protected function setUp(): void {
		$this->comments = $this->createMock(ICommentsManager::class);
		$this->comment  = $this->createMock(IComment::class);
		$this->comment->method('getId')->willReturn('77');
		$this->comment->method('getObjectId')->willReturn('task-1');
		$this->comment->method('getObjectType')->willReturn('openregister');
		$this->comment->method('getActorId')->willReturn('alice');
		$this->comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-01-01T00:00:00+00:00'));
		$this->comment->method('getMetaData')->willReturn(['externalId' => 'c-1', 'visibility' => 'internal']);
		$this->comments->method('get')->willReturn($this->comment);
		$this->comments->method('save')->willReturnCallback(function (): void {
			$this->order[] = 'save';
		});
		$this->comments->method('delete')->willReturnCallback(function (): bool {
			$this->order[] = 'delete';
			return true;
		});
	}

	private function service(): NoteService {
		$session = $this->createMock(IUserSession::class);
		$events  = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (ObjectNoteChangedEvent $event): void {
			$this->order[] = implode('|', [$event->getChange(), $event->getObjectUuid(), $event->getNoteId(), $event->getVisibility()]);
		});

		return (new NoteServiceBuilder())->build(store: new NoteStore(commentsManager: $this->comments, versions: $this->createMock(NoteVersionService::class)),
			context: new NoteContext(accounts: new NoteAccounts(userSession: $session, userManager: $this->createMock(IUserManager::class)), timeline: new NoteTimeline(
				visibility: new ObjectTimeline(
					new TimelineVisibilityService(
						new TimelineVisibilityPlatform($this->createMock(SchemaMapper::class), $session, $this->createMock(LoggerInterface::class)),
						$this->createMock(PermissionHandler::class),
						$this->createMock(AuditTrailMapper::class)
					),
					$this->createMock(ContainerInterface::class)
				),
				events: $events
			))
		);
	}

	public function testADeletedNoteIsAnnouncedAfterTheDelete(): void {
		$this->service()->deleteNote(77);

		$this->assertSame(['delete', 'deleted|task-1|77|internal'], $this->order);
	}

	public function testALockedNoteIsNeitherDeletedNorAnnounced(): void {
		$this->comment->method('getVerb')->willReturn(NoteLockService::LOCKED_VERB);

		try {
			$this->service()->deleteNote(77);
			$this->fail('A locked note was deleted');
		} catch (NoteLockedException $e) {
			$this->assertSame([], $this->order);
		}
	}

	public function testASyncRewriteIsAnnouncedAsAnEditAfterTheSave(): void {
		$this->comment->method('getMessage')->willReturn('Old text');

		$this->service()->syncNote(77, (new NoteDraft(objectUuid: 'task-1', message: 'New text'))->withExternalId('c-1'));

		$this->assertSame(['save', 'edited|task-1|77|internal'], $this->order);
	}

	public function testASyncThatChangesNothingAnnouncesNothing(): void {
		$this->comment->method('getMessage')->willReturn('Same');

		$this->service()->syncNote(77, (new NoteDraft(objectUuid: 'task-1', message: 'Same'))->withExternalId('c-1'));

		$this->assertSame([], $this->order);
	}
}
