<?php

/**
 * NotePosting creates notes as the session user, the system or a named author, and links them to their source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable Squiz.PHP.DisallowInlineIf.Found -- PHPUnit fixture defaults.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteComments;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NotePosting;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class NotePostingTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;
	private IUserSession&MockObject $userSession;
	private IEventDispatcher&MockObject $events;
	private EntryClosureCheckInterface&MockObject $closures;

	/** @var array<string, mixed> What the comment under test carries in its metadata. */
	private array $metaData = [];

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->events = $this->createMock(IEventDispatcher::class);
		$this->closures = $this->createMock(EntryClosureCheckInterface::class);
		$this->metaData = [];
	}

	private function posting(): NotePosting {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(
			static fn (?string $value): string => ($value === 'public') ? 'public' : 'internal'
		);

		return new NotePosting(
			comments: new NoteComments(
				store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->createMock(NoteVersionService::class)),
				context: new NoteContext(
					accounts: new NoteAccounts(userSession: $this->userSession, userManager: $this->createMock(IUserManager::class)),
					timeline: new NoteTimeline(visibility: $visibility, events: $this->events, closures: $this->closures)
				)
			)
		);
	}

	/**
	 * A comment whose metadata reads back what was written to it.
	 *
	 * @return IComment&MockObject The comment.
	 */
	private function comment(): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('41');
		$comment->method('getMessage')->willReturn('Called the applicant');
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn('anna');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-01T10:00:00+00:00'));
		$comment->method('getMetaData')->willReturnCallback(fn (): array => $this->metaData);
		$comment->method('setMetaData')->willReturnCallback(function (array $metaData) use ($comment): IComment {
			$this->metaData = $metaData;

			return $comment;
		});

		return $comment;
	}

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}

	public function testCreateNoteWithNobodySignedInIsRefusedBeforeAnythingIsStored(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->commentsManager->expects($this->never())->method('create');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No user logged in');

		$this->posting()->createNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'Called the applicant'));
	}

	public function testCreateNoteIsWrittenByTheSessionUser(): void {
		$this->userSession->method('getUser')->willReturn($this->user(uid: 'anna'));
		$this->commentsManager->expects($this->once())->method('create')
			->with('users', 'anna', 'openregister', 'obj-1')
			->willReturn($this->comment());

		$note = $this->posting()->createNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'Called the applicant'));

		$this->assertSame(41, $note['id']);
	}

	public function testAnEntryNoteWithNobodySignedInIsWrittenByTheSystem(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->commentsManager->expects($this->once())->method('create')
			->with(NotePosting::SYSTEM_ACTOR_TYPE, NotePosting::SYSTEM_ACTOR_ID, 'openregister', 'obj-1')
			->willReturn($this->comment());

		$this->posting()->createEntryNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'Imported'));
	}

	public function testAnEmptyAuthorIsRefusedBeforeAnythingIsStored(): void {
		$this->commentsManager->expects($this->never())->method('create');

		$this->expectExceptionMessage('A note needs an actor');

		$this->posting()->postNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'x'), author: new NoteAuthor(type: 'users', id: ' '));
	}

	public function testARecordClosedToNewEntriesTakesNoNote(): void {
		$this->closures->method('assertOpen')->willThrowException(new Exception('closed'));
		$this->commentsManager->expects($this->never())->method('create');

		$this->expectExceptionMessage('closed');

		$this->posting()->postNote(draft: new NoteDraft(objectUuid: 'obj-1', message: 'x'), author: new NoteAuthor(type: 'users', id: 'anna'));
	}

	public function testTheNoteIsAnnouncedAfterTheSaveWithItsText(): void {
		$order = [];
		$this->commentsManager->method('create')->willReturn($this->comment());
		$this->commentsManager->method('save')->willReturnCallback(function () use (&$order): void {
			$order[] = 'save';
		});
		$this->events->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			function (ObjectNoteAddedEvent $event) use (&$order): void {
				$order[] = 'announce';
				$this->assertSame('Called the applicant', $event->getMessage());
			}
		);

		$this->posting()->postNote(
			draft: new NoteDraft(objectUuid: 'obj-1', message: 'Called the applicant'),
			author: new NoteAuthor(type: 'users', id: 'anna')
		);

		$this->assertSame(['save', 'announce'], $order);
	}

	public function testANoteForNamedGroupsKeepsItsAudienceAndStaysInternal(): void {
		$this->commentsManager->method('create')->willReturn($this->comment());

		$note = $this->posting()->postNote(
			draft: new NoteDraft(objectUuid: 'obj-1', message: 'x', visibility: 'internal', audienceGroups: ['legal']),
			author: new NoteAuthor(type: 'users', id: 'anna')
		);

		$this->assertSame(['legal'], $this->metaData['audienceGroups']);
		$this->assertSame('internal', $note['visibility']);
	}

	public function testANoteForNamedGroupsCannotBePublic(): void {
		$this->commentsManager->method('create')->willReturn($this->comment());
		$this->commentsManager->expects($this->never())->method('save');

		$this->expectException(InvalidArgumentException::class);

		$this->posting()->postNote(
			draft: new NoteDraft(objectUuid: 'obj-1', message: 'x', visibility: 'public', audienceGroups: ['legal']),
			author: new NoteAuthor(type: 'users', id: 'anna')
		);
	}

	public function testLinkingANoteRecordsItsExternalIdAndSavesIt(): void {
		$comment = $this->comment();
		$this->commentsManager->method('get')->with('41')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save')->with($comment);
		$source = NoteSource::fromArray(['externalId' => 'JIRA-7']);
		$this->assertNotNull($source);

		$note = $this->posting()->linkNote(noteId: 41, source: $source);

		$this->assertSame('JIRA-7', $note['externalId']);
	}
}//end class
