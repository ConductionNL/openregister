<?php

/**
 * NoteService edges: a note that is gone, the count, the lock holder's name, an audience on a bare comment.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The NoteService paths the reply, lock and version tests do not walk.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\NoteService::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteTimeline::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteLockService::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteReplies::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteCommentView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteExternalId::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteMetadata::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NotePoster::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteSyncFields::class)]
class NoteServiceEdgesTest extends TestCase {

	private const CASE_UUID = 'cccccccc-0000-4000-8000-000000000031';

	/**
	 * The comments store double.
	 *
	 * @var ICommentsManager&MockObject
	 */
	private ICommentsManager $manager;

	/**
	 * The account directory double.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $users;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->manager = $this->createMock(ICommentsManager::class);
		$this->users   = $this->createMock(IUserManager::class);
	}//end setUp()

	/**
	 * The service, with a signed-in handler.
	 *
	 * @return NoteService
	 */
	private function service(): NoteService {
		$handler = $this->createMock(IUser::class);
		$handler->method('getUID')->willReturn('handler');
		$handler->method('getDisplayName')->willReturn('Case Handler');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($handler);

		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => ($value ?? 'internal'));
		$visibility->method('filterRows')->willReturnArgument(0);

		return new NoteService(
			commentsManager: $this->manager,
			accounts: new NoteAccounts(userSession: $session, userManager: $this->users),
			versions: $this->createMock(NoteVersionService::class),
			timeline: new \OCA\OpenRegister\Files\Service\NoteTimeline(
				visibility: $visibility
			)
		);
	}//end service()

	/**
	 * A comment double with fixed metadata.
	 *
	 * @param string     $verb     Its verb.
	 * @param array|null $metaData Its metadata.
	 *
	 * @return IComment&MockObject
	 */
	private function comment(string $verb='comment', ?array $metaData=null): IComment {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('41');
		$comment->method('getObjectId')->willReturn(self::CASE_UUID);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn('handler');
		$comment->method('getVerb')->willReturn($verb);
		$comment->method('getMessage')->willReturn('Called the applicant');
		$comment->method('getParentId')->willReturn('0');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-07T09:00:00+00:00'));
		$comment->method('getMetaData')->willReturn($metaData);

		return $comment;
	}//end comment()

	/**
	 * A note the comments store no longer holds reads as not found.
	 *
	 * @return void
	 */
	public function testANoteThatIsGoneIsNotFound(): void {
		$this->manager->method('get')->with('77')->willThrowException(new CommentsNotFoundException());

		try {
			$this->service()->getNote(noteId: 77);
			$this->fail('A missing note must not be returned.');
		} catch (Exception $e) {
			$this->assertSame('Note not found', $e->getMessage());
			$this->assertSame(0, $e->getCode(), 'the store said gone, not the audience check');
		}
	}//end testANoteThatIsGoneIsNotFound()

	/**
	 * The count asks the store for OpenRegister's comments on that object.
	 *
	 * @return void
	 */
	public function testTheCountIsTheStoresCountForTheObject(): void {
		$this->manager->expects($this->once())->method('getNumberOfCommentsForObject')
			->with('openregister', self::CASE_UUID)
			->willReturn(3);

		$this->assertSame(3, $this->service()->countNotesForObject(objectUuid: self::CASE_UUID));
	}//end testTheCountIsTheStoresCountForTheObject()

	/**
	 * A locked note names who locked it by display name; an unknown account by its id.
	 *
	 * @return void
	 */
	public function testALockedNoteNamesItsLockHolder(): void {
		$supervisor = $this->createMock(IUser::class);
		$supervisor->method('getDisplayName')->willReturn('Sanne Supervisor');
		$this->users->method('get')->willReturnMap([['supervisor', $supervisor]]);

		$locked = $this->comment(verb: NoteService::LOCKED_VERB, metaData: ['lock' => ['by' => 'supervisor', 'at' => '2026-12-07T09:05:00+00:00']]);
		$this->manager->method('get')->willReturn($locked);
		$note = $this->service()->getNote(noteId: 41);

		$this->assertTrue($note['locked']);
		$this->assertSame('supervisor', $note['lockedBy']);
		$this->assertSame('Sanne Supervisor', $note['lockedByDisplayName']);
		$this->assertSame('2026-12-07T09:05:00+00:00', $note['lockedAt']);
	}//end testALockedNoteNamesItsLockHolder()

	/**
	 * A lock by an account that no longer exists shows the account id.
	 *
	 * @return void
	 */
	public function testALockByAGoneAccountShowsTheId(): void {
		$this->users->method('get')->willReturn(null);
		$this->manager->method('get')->willReturn(
			$this->comment(verb: NoteService::LOCKED_VERB, metaData: ['lock' => ['by' => 'left-the-team', 'at' => '2026-12-07T09:05:00+00:00']])
		);

		$this->assertSame('left-the-team', $this->service()->getNote(noteId: 41)['lockedByDisplayName']);
	}//end testALockByAGoneAccountShowsTheId()

	/**
	 * An unlocked note names nobody.
	 *
	 * @return void
	 */
	public function testAnUnlockedNoteNamesNobody(): void {
		$this->users->method('get')->willReturn(null);
		$this->manager->method('get')->willReturn($this->comment());

		$note = $this->service()->getNote(noteId: 41);

		$this->assertFalse($note['locked']);
		$this->assertNull($note['lockedBy']);
		$this->assertNull($note['lockedByDisplayName']);
	}//end testAnUnlockedNoteNamesNobody()

	/**
	 * Named groups land on a comment whose metadata reads back empty, beside nothing else.
	 *
	 * @return void
	 */
	public function testAudienceGroupsAreWrittenOnACommentWithoutMetadata(): void {
		$comment = $this->comment();
		$written = [];
		$comment->method('setMetaData')->willReturnCallback(
			static function (?array $metaData) use (&$written, $comment): IComment {
				$written[] = $metaData;
				return $comment;
			}
		);
		$this->manager->method('create')->with('users', 'handler', 'openregister', self::CASE_UUID)->willReturn($comment);
		$this->manager->expects($this->once())->method('save')->with($comment);

		$this->service()->createNote(
			draft: new NoteDraft(objectUuid: self::CASE_UUID, message: 'For the legal team', visibility: 'internal', audienceGroups: ['legal', 'privacy'])
		);

		$this->assertSame(
			[
				['visibility' => 'internal'],
				['audienceGroups' => ['legal', 'privacy']],
			],
			$written,
			'the visibility and the audience are each written onto the metadata the comment hands back'
		);
	}//end testAudienceGroupsAreWrittenOnACommentWithoutMetadata()
}//end class
