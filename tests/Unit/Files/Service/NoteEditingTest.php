<?php

/**
 * NoteEditing edits, locks and deletes notes, and keeps a locked note and another author's text as they are.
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
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteComments;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteEditing;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class NoteEditingTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;
	private IUserSession&MockObject $userSession;
	private NoteVersionService&MockObject $versions;
	private IEventDispatcher&MockObject $events;

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->versions = $this->createMock(NoteVersionService::class);
		$this->versions->method('summaries')->willReturn([]);
		$this->events = $this->createMock(IEventDispatcher::class);
	}

	private function editing(?AudienceGroupCheckInterface $audience = null): NoteEditing {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(
			static fn (?string $value): string => ($value === 'public') ? 'public' : 'internal'
		);

		return new NoteEditing(
			comments: new NoteComments(
				store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->versions),
				context: new NoteContext(
					accounts: new NoteAccounts(userSession: $this->userSession, userManager: $this->createMock(IUserManager::class)),
					timeline: new NoteTimeline(visibility: $visibility, events: $this->events, audience: $audience)
				)
			)
		);
	}

	/**
	 * A stored note by the given author, locked or not, with the given metadata.
	 *
	 * @param string               $actorId  Who wrote it.
	 * @param bool                 $locked   Whether it carries the lock verb.
	 * @param array<string, mixed> $metaData Its metadata.
	 *
	 * @return IComment&MockObject The comment, also returned by the comments manager.
	 */
	private function stored(string $actorId = 'anna', bool $locked = false, array $metaData = []): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('41');
		$comment->method('getObjectId')->willReturn('obj-1');
		$comment->method('getMessage')->willReturn('Called the applicant');
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn($actorId);
		$comment->method('getVerb')->willReturn(($locked === true) ? NoteLockService::LOCKED_VERB : 'comment');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-01T10:00:00+00:00'));
		$comment->method('getMetaData')->willReturn($metaData);
		$this->commentsManager->method('get')->with('41')->willReturn($comment);

		return $comment;
	}

	private function signedIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	public function testAnEditWithNobodySignedInIsRefused(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->commentsManager->expects($this->never())->method('save');

		$this->expectExceptionMessage('No user logged in');

		$this->editing()->editNote(noteId: 41, edit: new NoteEdit(message: 'new'));
	}

	public function testTheAuthorEditsTheTextAndTheOldTextIsKept(): void {
		$this->signedIn(uid: 'anna');
		$comment = $this->stored(actorId: 'anna');
		$this->versions->expects($this->once())->method('record')->with($comment, 'anna');
		$comment->expects($this->once())->method('setMessage')->with('Called the applicant twice');
		$this->commentsManager->expects($this->once())->method('save')->with($comment);
		$this->events->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(ObjectNoteChangedEvent::class));

		$note = $this->editing()->editNote(noteId: 41, edit: new NoteEdit(message: 'Called the applicant twice'));

		$this->assertSame(41, $note['id']);
	}

	public function testALockedNoteIsNotEdited(): void {
		$this->signedIn(uid: 'anna');
		$this->stored(actorId: 'anna', locked: true);
		$this->versions->expects($this->never())->method('record');
		$this->commentsManager->expects($this->never())->method('save');

		try {
			$this->editing()->editNote(noteId: 41, edit: new NoteEdit(message: 'new'));
			$this->fail('A locked note was edited');
		} catch (NoteLockedException $e) {
			$this->assertSame(41, $e->getNoteId());
		}
	}

	public function testAnotherAuthorsTextIsNotRewrittenWithoutTheManageRight(): void {
		$this->signedIn(uid: 'bert');
		$this->stored(actorId: 'anna');
		$this->commentsManager->expects($this->never())->method('save');

		$this->expectException(NoteEditForbiddenException::class);

		$this->editing()->editNote(noteId: 41, edit: new NoteEdit(message: 'new', mayManage: false));
	}

	public function testAManagerMayRewriteAnotherAuthorsText(): void {
		$this->signedIn(uid: 'bert');
		$this->stored(actorId: 'anna');
		$this->commentsManager->expects($this->once())->method('save');

		$this->editing()->editNote(noteId: 41, edit: new NoteEdit(message: 'new', mayManage: true));
	}

	public function testANoteForNamedGroupsIsNotMadePublic(): void {
		$this->signedIn(uid: 'anna');
		$this->stored(actorId: 'anna', metaData: ['audienceGroups' => ['legal']]);
		$this->commentsManager->expects($this->never())->method('save');
		$inLegal = $this->createMock(AudienceGroupCheckInterface::class);
		$inLegal->method('mayReadGroups')->willReturn(true);

		$this->expectException(NoteEditForbiddenException::class);

		$this->editing(audience: $inLegal)->editNote(noteId: 41, edit: new NoteEdit(visibility: 'public'));
	}

	public function testALockedNoteIsNotDeleted(): void {
		$this->stored(locked: true);
		$this->commentsManager->expects($this->never())->method('delete');
		$this->versions->expects($this->never())->method('forget');

		$this->expectException(NoteLockedException::class);

		$this->editing()->deleteNote(noteId: 41);
	}

	public function testADeletedNoteIsAnnouncedAndLosesItsHistory(): void {
		$this->stored();
		$this->commentsManager->expects($this->once())->method('delete')->with('41');
		$this->events->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(ObjectNoteChangedEvent::class));
		$this->versions->expects($this->once())->method('forget')->with([41]);

		$this->editing()->deleteNote(noteId: 41);
	}

	public function testAnAttributionWithoutAnAuthorIsRefused(): void {
		$this->commentsManager->expects($this->never())->method('save');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);

		$this->editing()->attributeNote(noteId: 41, attribution: new NoteAttribution(author: new NoteAuthor(type: 'users', id: '')));
	}
}//end class
