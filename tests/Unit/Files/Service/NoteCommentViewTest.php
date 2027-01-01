<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use DateTime;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteCommentView;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteMetadata;
use OCA\OpenRegister\Files\Service\NoteReplies;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A note's comment as the array the API returns.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteCommentViewTest extends TestCase {

	private IUserSession&MockObject $session;

	private IUserManager&MockObject $users;

	private NoteCommentView $view;

	protected function setUp(): void {
		parent::setUp();
		$this->session = $this->createMock(IUserSession::class);
		$this->users   = $this->createMock(IUserManager::class);
		$manager       = $this->createMock(ICommentsManager::class);
		$visibility    = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => $value ?? 'internal');
		$accounts   = new NoteAccounts(userSession: $this->session, userManager: $this->users);
		$this->view = new NoteCommentView(
			accounts: $accounts,
			lockService: new NoteLockService(commentsManager: $manager, accounts: $accounts),
			metadata: new NoteMetadata(visibility: $visibility),
			replies: new NoteReplies(commentsManager: $manager, visibility: $visibility)
		);
	}//end setUp()

	public function testAUserNoteCarriesTheAuthorsNameAndTheReadersOwnership(): void {
		$this->users->method('get')->with('alice')->willReturn($this->user(uid: 'alice', name: 'Alice A.'));
		$this->session->method('getUser')->willReturn($this->user(uid: 'alice', name: 'Alice A.'));

		$note = $this->view->commentToArray(comment: $this->comment(actorType: 'users', metaData: ['visibility' => 'public', 'audienceGroups' => ['board']]));

		$this->assertSame(5, $note['id']);
		$this->assertSame('hello', $note['message']);
		$this->assertSame('Alice A.', $note['actorDisplayName']);
		$this->assertTrue($note['isCurrentUser']);
		$this->assertSame('public', $note['visibility']);
		$this->assertSame(['board'], $note['audienceGroups']);
		$this->assertFalse($note['locked']);
		$this->assertNull($note['lockedBy']);
		$this->assertSame(0, $note['versionCount']);
		$this->assertNull($note['parentId']);
		$this->assertSame('2027-01-02T03:04:05+00:00', $note['createdAt']);
	}//end testAUserNoteCarriesTheAuthorsNameAndTheReadersOwnership()

	/**
	 * A note has no page of its own in the app that stores it, so the note record carries no url.
	 *
	 * @spec openspec/specs/relation-resource-urls/spec.md#requirement-leaf-relation-records-shall-carry-the-owning-apps-deep-link-url
	 */
	public function testANoteIsLeftNonNavigatingWithNoUrl(): void {
		$this->users->method('get')->with('alice')->willReturn($this->user(uid: 'alice', name: 'Alice A.'));
		$this->session->method('getUser')->willReturn($this->user(uid: 'alice', name: 'Alice A.'));

		$note = $this->view->commentToArray(comment: $this->comment(actorType: 'users', metaData: ['visibility' => 'public']));

		$this->assertArrayNotHasKey('url', $note);
		$this->assertSame('hello', $note['message']);
	}//end testANoteIsLeftNonNavigatingWithNoUrl()

	public function testAnUnknownUserIsShownByIdAndAnotherReaderDoesNotOwnIt(): void {
		$this->users->method('get')->willReturn(null);
		$this->session->method('getUser')->willReturn($this->user(uid: 'bob', name: 'Bob'));

		$note = $this->view->commentToArray(comment: $this->comment(actorType: 'users', metaData: null));

		$this->assertSame('alice', $note['actorDisplayName']);
		$this->assertFalse($note['isCurrentUser']);
		$this->assertSame('internal', $note['visibility']);
		$this->assertSame([], $note['audienceGroups']);
	}//end testAnUnknownUserIsShownByIdAndAnotherReaderDoesNotOwnIt()

	public function testANoteWithoutASessionIsNobodysOwn(): void {
		$this->session->method('getUser')->willReturn(null);

		$note = $this->view->commentToArray(comment: $this->comment(actorType: 'system', metaData: ['externalId' => 'ext-9']));

		$this->assertFalse($note['isCurrentUser']);
		$this->assertSame('alice', $note['actorDisplayName']);
		$this->assertSame('ext-9', $note['externalId']);
	}//end testANoteWithoutASessionIsNobodysOwn()

	private function comment(string $actorType, ?array $metaData): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('5');
		$comment->method('getMessage')->willReturn('hello');
		$comment->method('getActorType')->willReturn($actorType);
		$comment->method('getActorId')->willReturn('alice');
		$comment->method('getCreationDateTime')->willReturn(new DateTime('2027-01-02T03:04:05+00:00'));
		$comment->method('getMetaData')->willReturn($metaData);
		$comment->method('getParentId')->willReturn('0');
		$comment->method('getChildrenCount')->willReturn(0);
		$comment->method('getVerb')->willReturn('comment');

		return $comment;
	}//end comment()

	private function user(string $uid, string $name): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($name);

		return $user;
	}//end user()
}//end class
