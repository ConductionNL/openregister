<?php

/**
 * The NoteSyncing and NoteChangeAnnouncing traits of NoteService, on a small host class.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- the host classes exist only for this test.

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use Exception;
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Files\Service\NoteChangeAnnouncing;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteSyncing;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * The note writer methods the traits implement.
 */
abstract class NoteWriterParent {

	abstract public function syncNote(int $noteId, NoteDraft $draft): array;

	abstract public function attributeNote(int $noteId, NoteAttribution $attribution): array;
}

/**
 * NoteService's collaborators, as the traits read them.
 */
final class NoteTraitHost extends NoteWriterParent {
	use NoteSyncing;
	use NoteChangeAnnouncing;

	public function __construct(
		public NoteLockService $lockService,
		public NoteVersionService $versions,
		public ICommentsManager $commentsManager,
		public NoteTimeline $timeline,
		private IComment $comment,
	) {
		// Stand-ins for NoteService's NoteCommentView and NoteMetadata, which the traits call.
		$this->view     = new class {
			public function commentToArray(IComment $comment): array {
				return ['id' => (string)$comment->getId(), 'message' => $comment->getMessage()];
			}
		};
		$this->metadata = new class {
			public function readVisibility(IComment $comment): string {
				return 'public';
			}
		};
	}

	public object $view;

	public object $metadata;

	private function loadComment(int $noteId): IComment {
		return $this->comment;
	}

	public function deleted(IComment $comment): void {
		$this->announceDelete(comment: $comment);
	}
}

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
 */
class NoteSyncingTraitsTest extends TestCase {

	/** @var list<ObjectNoteChangedEvent> */
	private array $events = [];

	private string $message = 'old text';

	/**
	 * @param array<string, mixed>|null $metaData
	 */
	private function comment(?array $metaData = ['externalId' => 'ext-1']): IComment {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('5');
		$comment->method('getObjectId')->willReturn('obj-1');
		$comment->method('getActorId')->willReturn('alice');
		$comment->method('getMetaData')->willReturn($metaData);
		$comment->method('getMessage')->willReturnCallback(fn (): string => $this->message);
		$comment->method('setMessage')->willReturnCallback(function (string $message) use ($comment): IComment {
			$this->message = $message;
			return $comment;
		});

		return $comment;
	}

	private function host(IComment $comment, ICommentsManager $manager, bool $locked = false, ?NoteVersionService $versions = null): NoteTraitHost {
		$locks = $this->createMock(NoteLockService::class);
		$locks->method('isLocked')->willReturn($locked);
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->events[] = $event;
		});

		return new NoteTraitHost(
			$locks,
			$versions ?? $this->createMock(NoteVersionService::class),
			$manager,
			new NoteTimeline($this->createMock(ObjectTimelineInterface::class), $events),
			$comment
		);
	}

	public function testASyncWithNewTextRewritesSavesAndAnnouncesTheEdit(): void {
		$comment = $this->comment();
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->once())->method('save')->with($comment);
		$versions = $this->createMock(NoteVersionService::class);
		$versions->expects($this->once())->method('record')->with($comment, 'alice')->willReturnCallback(function (): void {
			$this->assertSame('old text', $this->message, 'the version is recorded before the text changes');
		});

		$result = $this->host($comment, $manager, versions: $versions)->syncNote(5, (new NoteDraft('obj-1', 'new text'))->withExternalId('ext-1'));

		$this->assertSame(['synced' => true, 'id' => '5', 'message' => 'new text'], $result);
		$this->assertCount(1, $this->events);
		$this->assertSame(ObjectNoteChangedEvent::EDITED, $this->events[0]->getChange());
		$this->assertSame('obj-1', $this->events[0]->getObjectUuid());
		$this->assertSame('5', $this->events[0]->getNoteId());
		$this->assertSame('public', $this->events[0]->getVisibility());
	}

	public function testASyncWithTheSameTextSavesNothing(): void {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->never())->method('save');

		$result = $this->host($this->comment(), $manager)->syncNote(5, (new NoteDraft('obj-1', 'old text'))->withExternalId('ext-1'));

		$this->assertFalse($result['synced']);
		$this->assertSame([], $this->events);
	}

	public function testASyncOfANoteFromAnotherSourceOrWrittenHereIsRefusedAndSavesNothing(): void {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->never())->method('save');

		foreach ([['externalId' => 'ext-2'], null] as $metaData) {
			try {
				$this->host($this->comment($metaData), $manager)->syncNote(5, (new NoteDraft('obj-1', 'x'))->withExternalId('ext-1'));
				$this->fail('a sync of another note was accepted');
			} catch (Exception $error) {
				$this->assertSame(409, $error->getCode());
			}
		}

		$this->assertSame('old text', $this->message);
		$this->assertSame([], $this->events);
	}

	public function testAttributingWithoutAnAuthorIsRefused(): void {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->never())->method('save');

		try {
			$this->host($this->comment(), $manager)->attributeNote(5, new NoteAttribution(new NoteAuthor(' ', 'id')));
			$this->fail('a blank author type was accepted');
		} catch (Exception $error) {
			$this->assertSame(400, $error->getCode());
		}

		$this->expectExceptionMessage('A note needs an author');
		$this->host($this->comment(), $manager)->attributeNote(5, new NoteAttribution(new NoteAuthor('user', '')));
	}

	public function testAttributingSavesTheNote(): void {
		$comment = $this->comment();
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->once())->method('save')->with($comment);

		$this->assertSame(['id' => '5', 'message' => 'old text'], $this->host($comment, $manager)->attributeNote(5, new NoteAttribution(new NoteAuthor('jira', 'u-7'), 'Ann')));
	}

	/**
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function testADeleteIsAnnounced(): void {
		$this->host($this->comment(), $this->createMock(ICommentsManager::class))->deleted($this->comment());

		$this->assertSame(ObjectNoteChangedEvent::DELETED, $this->events[0]->getChange());
	}
}
