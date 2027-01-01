<?php

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable Squiz.PHP.DisallowInlineIf.Found -- PHPUnit fixture defaults.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityPlatform;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class NoteServiceTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;
	private IUserSession&MockObject $userSession;
	private IUserManager&MockObject $userManager;
	private LoggerInterface&MockObject $logger;
	private TimelineVisibilityService $visibility;
	private NoteVersionService&MockObject $versions;
	private NoteService $service;

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->visibility = new TimelineVisibilityService(
			new TimelineVisibilityPlatform($this->createMock(SchemaMapper::class), $this->userSession, $this->logger),
			$this->createMock(PermissionHandler::class),
			$this->createMock(AuditTrailMapper::class)
		);

		$this->versions = $this->createMock(NoteVersionService::class);

		$this->service = new NoteService(
			commentsManager: $this->commentsManager,
			accounts: new NoteAccounts(
				userSession: $this->userSession,
				userManager: $this->userManager
			),
			versions: $this->versions,
			timeline: new \OCA\OpenRegister\Files\Service\NoteTimeline(
				visibility: new \OCA\OpenRegister\Notifications\Service\ObjectTimeline($this->visibility, $this->createMock(\Psr\Container\ContainerInterface::class))
			)
		);
	}

	private function createComment(string $id, string $message, string $actorId, string $createdAt = '2024-01-01T00:00:00+00:00'): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn($id);
		$comment->method('getMessage')->willReturn($message);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn($actorId);
		$comment->method('getCreationDateTime')->willReturn(new \DateTime($createdAt));
		return $comment;
	}

	private function createUser(string $uid, string $displayName = 'User'): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($displayName);
		return $user;
	}

	public function testGetNotesForObjectReturnsNotes(): void {
		$comment = $this->createComment('1', 'Hello', 'admin');
		$adminUser = $this->createUser('admin', 'Administrator');

		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($adminUser);
		$this->userSession->method('getUser')->willReturn($adminUser);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertCount(1, $result);
		$this->assertSame(1, $result[0]['id']);
		$this->assertSame('Hello', $result[0]['message']);
		$this->assertSame('users', $result[0]['actorType']);
		$this->assertSame('admin', $result[0]['actorId']);
		$this->assertSame('Administrator', $result[0]['actorDisplayName']);
		$this->assertTrue($result[0]['isCurrentUser']);
	}

	public function testGetNotesForObjectEmpty(): void {
		$this->commentsManager->method('getForObject')->willReturn([]);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame([], $result);
	}

	public function testGetNotesForObjectWithLimitAndOffset(): void {
		$this->commentsManager->expects($this->once())
			->method('getForObject')
			->with('openregister', 'obj-uuid', 10, 5)
			->willReturn([]);

		$this->service->listNotes(new ObjectNotesQuery(objectUuid: 'obj-uuid', page: new ListQuery(limit: 10, offset: 5)));
	}

	public function testGetNotesForObjectIsCurrentUserFalse(): void {
		$comment = $this->createComment('1', 'Hello', 'other-user');
		$otherUser = $this->createUser('other-user', 'Other User');
		$currentUser = $this->createUser('admin', 'Admin');

		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($otherUser);
		$this->userSession->method('getUser')->willReturn($currentUser);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertFalse($result[0]['isCurrentUser']);
	}

	public function testGetNotesForObjectNoCurrentUser(): void {
		$comment = $this->createComment('1', 'Hello', 'admin');

		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn(null);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertFalse($result[0]['isCurrentUser']);
		// When user manager returns null, actorDisplayName falls back to actorId
		$this->assertSame('admin', $result[0]['actorDisplayName']);
	}

	public function testCreateNoteSuccess(): void {
		$user = $this->createUser('admin', 'Admin');
		$comment = $this->createComment('1', 'New note', 'admin');

		$this->userSession->method('getUser')->willReturn($user);
		$this->commentsManager->method('create')->willReturn($comment);
		$comment->expects($this->once())->method('setVerb')->with('comment');
		$this->commentsManager->expects($this->once())->method('save');
		$this->userManager->method('get')->willReturn($user);

		$result = $this->service->createNote(new NoteDraft(objectUuid: 'obj-uuid', message: 'New note'));

		$this->assertSame(1, $result['id']);
		$this->assertSame('New note', $result['message']);
	}

	/**
	 * A copied note keeps its source id in its metadata and shows it as `externalId`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testANoteCopiedFromAnotherSystemKeepsItsSourceId(): void {
		$user = $this->createUser('admin', 'Admin');
		$comment = $this->createComment('1', 'Copied', 'admin');
		$metaData = null;
		$comment->method('setMetaData')->willReturnCallback(function (?array $data) use (&$metaData, $comment) {
			$metaData = $data;
			return $comment;
		});
		$comment->method('getMetaData')->willReturnCallback(function () use (&$metaData): ?array {
			return $metaData;
		});

		$this->userSession->method('getUser')->willReturn($user);
		$this->commentsManager->method('create')->willReturn($comment);
		$this->userManager->method('get')->willReturn($user);

		$result = $this->service->createNote((new NoteDraft(objectUuid: 'obj-uuid', message: 'Copied'))->withExternalId(' c-1 '));

		$this->assertSame('c-1', $metaData['externalId']);
		$this->assertSame('c-1', $result['externalId']);
	}

	/**
	 * An author without an account reads with its stored name and as external, never as an account with that id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testAnExternalAuthorReadsWithItsStoredName(): void {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('7');
		$comment->method('getMessage')->willReturn('Hi');
		$comment->method('getActorType')->willReturn('external');
		$comment->method('getActorId')->willReturn('admin');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2024-03-01T09:30:00+00:00'));
		$comment->method('getMetaData')->willReturn(['actorDisplayName' => 'Jane Doe (tracker)']);
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->expects($this->never())->method('get')->with('admin');

		$note = $this->service->getNotesForObject('obj-uuid')[0];

		$this->assertSame('Jane Doe (tracker)', $note['actorDisplayName']);
		$this->assertTrue($note['isExternal']);
		$this->assertSame('2024-03-01T09:30:00+00:00', $note['createdAt']);
	}

	/**
	 * Linking an existing note writes its source id and link, keeps its other metadata and saves it.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testLinkingANoteWritesItsSourceAndKeepsItsText(): void {
		$comment = $this->createStatefulComment('9', 'Old text', 'admin', ['visibility' => 'public']);
		$comment->expects($this->never())->method('setMessage');
		$this->commentsManager->method('get')->with('9')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save')->with($comment);

		$note = $this->service->linkNote(9, \OCA\OpenRegister\Kernel\Contracts\Value\NoteSource::fromArray(['system' => 'tracker', 'externalId' => 'c-1']));

		$this->assertSame('c-1', $note['externalId']);
		$this->assertSame(['system' => 'tracker', 'externalId' => 'c-1'], $note['sourceLink']);
		$this->assertSame('public', $note['visibility']);
		$this->assertSame('Old text', $note['message']);
	}

	/**
	 * Unlinking a synced note removes its source id and link, keeps its text and other metadata, and saves it.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testUnlinkingANoteRemovesItsSourceAndKeepsItsText(): void {
		$comment = $this->createStatefulComment(
			'9',
			'Old text',
			'admin',
			['visibility' => 'public', 'externalId' => 'c-1', 'sourceLink' => ['system' => 'tracker', 'externalId' => 'c-1', 'metadata' => ['originalAuthorId' => 'acc-7']], 'syncedText' => 'abc']
		);
		$comment->expects($this->never())->method('setMessage');
		$this->commentsManager->method('get')->with('9')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save')->with($comment);

		$note = $this->service->unlinkNote(9);

		$this->assertSame(['visibility' => 'public'], $comment->getMetaData());
		$this->assertArrayNotHasKey('externalId', $note);
		$this->assertArrayNotHasKey('sourceLink', $note);
		$this->assertSame('Old text', $note['message']);
		$this->assertSame('public', $note['visibility']);
	}

	/**
	 * Unlinking a note that has no source link changes and saves nothing.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testUnlinkingANoteWithoutASourceSavesNothing(): void {
		$comment = $this->createStatefulComment('9', 'Plain text', 'admin', ['visibility' => 'internal']);
		$this->commentsManager->method('get')->with('9')->willReturn($comment);
		$this->commentsManager->expects($this->never())->method('save');

		$note = $this->service->unlinkNote(9);

		$this->assertSame(['visibility' => 'internal'], $comment->getMetaData());
		$this->assertSame('Plain text', $note['message']);
	}

	/**
	 * Attributing an adopted note files it under the external author with the source's name; its text stays.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-adopting-a-note-can-set-its-author-req-syn-012
	 */
	public function testAttributingANoteSetsItsActorAndShownName(): void {
		$comment = $this->createStatefulComment('9', 'Old text', 'sync-bot', ['visibility' => 'public']);
		$comment->expects($this->never())->method('setMessage');
		$comment->expects($this->once())->method('setActor')->with('external', 'jira-7');
		$this->commentsManager->method('get')->with('9')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save')->with($comment);

		$this->service->attributeNote(9, new \OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution(new NoteAuthor('external', 'jira-7'), 'Remco (Jira)'));

		$this->assertSame(['visibility' => 'public', 'actorDisplayName' => 'Remco (Jira)'], $comment->getMetaData());
	}

	/**
	 * Attributing a note to an account drops a shown name an external author left behind.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-adopting-a-note-can-set-its-author-req-syn-012
	 */
	public function testAttributingANoteToAnAccountDropsTheShownName(): void {
		$comment = $this->createStatefulComment('9', 'Old text', 'sync-bot', ['actorDisplayName' => 'Old name']);
		$comment->expects($this->once())->method('setActor')->with('users', 'anna');
		$this->commentsManager->method('get')->willReturn($comment);

		$this->service->attributeNote(9, new \OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution(new NoteAuthor('users', 'anna'), 'Ignored'));

		$this->assertSame([], $comment->getMetaData());
	}

	public function testAttributingANoteToABlankActorIsRefused(): void {
		$this->commentsManager->expects($this->never())->method('save');
		$this->expectExceptionCode(400);

		$this->service->attributeNote(9, new \OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution(new NoteAuthor('users', ' ')));
	}

	/**
	 * A sync rewrites a linked note's text, keeping the old text as a version by its author.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	public function testASyncRewritesTheTextOfTheNoteLinkedToTheSource(): void {
		$comment = $this->createStatefulComment('9', 'Old text', 'ext-author', [\OCA\OpenRegister\Files\Service\NoteExternalId::KEY => 'c-1']);
		$comment->expects($this->once())->method('setMessage')->with('New text');
		$this->commentsManager->method('get')->with('9')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save')->with($comment);
		$this->versions->expects($this->once())->method('record')->with($comment, 'ext-author');

		$note = $this->service->syncNote(9, (new \OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft('obj-uuid', 'New text'))->withExternalId('c-1'));

		$this->assertTrue($note['synced']);
	}

	public function testASyncOfAnUnchangedTextSavesNothing(): void {
		$comment = $this->createStatefulComment('9', 'Same', 'ext-author', [\OCA\OpenRegister\Files\Service\NoteExternalId::KEY => 'c-1']);
		$comment->expects($this->never())->method('setMessage');
		$this->commentsManager->method('get')->willReturn($comment);
		$this->commentsManager->expects($this->never())->method('save');
		$this->versions->expects($this->never())->method('record');

		$note = $this->service->syncNote(9, (new \OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft('obj-uuid', 'Same'))->withExternalId('c-1'));

		$this->assertFalse($note['synced']);
	}

	public function testASyncNeverRewritesANoteOfAnotherSourceOrNone(): void {
		$other = $this->createStatefulComment('9', 'Old', 'admin', [\OCA\OpenRegister\Files\Service\NoteExternalId::KEY => 'c-2']);
		$local = $this->createStatefulComment('9', 'Old', 'admin', null);
		$other->expects($this->never())->method('setMessage');
		$local->expects($this->never())->method('setMessage');
		$this->commentsManager->method('get')->willReturnOnConsecutiveCalls($other, $local);
		$this->commentsManager->expects($this->never())->method('save');

		foreach (['another source', 'no source'] as $case) {
			try {
				$this->service->syncNote(9, (new \OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft('obj-uuid', 'New'))->withExternalId('c-1'));
				$this->fail('a note of ' . $case . ' was rewritten');
			} catch (\Exception $e) {
				$this->assertSame(409, $e->getCode(), $case);
			}
		}
	}

	/**
	 * A note written here has no `externalId` field.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function testANoteWrittenHereHasNoSourceId(): void {
		$user = $this->createUser('admin', 'Admin');
		$comment = $this->createComment('1', 'Mine', 'admin');

		$this->userSession->method('getUser')->willReturn($user);
		$this->commentsManager->method('create')->willReturn($comment);
		$this->userManager->method('get')->willReturn($user);

		$this->assertArrayNotHasKey('externalId', $this->service->createNote(new NoteDraft(objectUuid: 'obj-uuid', message: 'Mine')));
	}

	public function testCreateNoteThrowsWhenNoUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No user logged in');

		$this->service->createNote(new NoteDraft(objectUuid: 'obj-uuid', message: 'Note text'));
	}

	public function testDeleteNoteSuccess(): void {
		$comment = $this->createComment('5', 'To delete', 'admin');

		$this->commentsManager->method('get')->with('5')->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('delete')->with('5');

		$this->service->deleteNote(5);
	}

	public function testDeleteNoteNotFound(): void {
		$this->commentsManager->method('get')
			->willThrowException(new CommentsNotFoundException());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Note not found');

		$this->service->deleteNote(999);
	}

	public function testDeleteNotesForObject(): void {
		// The notes are walked first so their histories can go with them.
		$this->commentsManager->method('getForObject')->willReturn([]);
		$this->commentsManager->expects($this->once())
			->method('deleteCommentsAtObject')
			->with('openregister', 'obj-uuid');

		$this->service->deleteNotesForObject('obj-uuid');
	}

	public function testGetNotesForObjectMultiple(): void {
		$comment1 = $this->createComment('1', 'First', 'admin');
		$comment2 = $this->createComment('2', 'Second', 'user1');

		$adminUser = $this->createUser('admin', 'Admin');
		$user1 = $this->createUser('user1', 'User One');

		$this->commentsManager->method('getForObject')->willReturn([$comment1, $comment2]);
		$this->userManager->method('get')->willReturnMap([
			['admin', $adminUser],
			['user1', $user1],
		]);
		$this->userSession->method('getUser')->willReturn($adminUser);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertCount(2, $result);
		$this->assertSame('Admin', $result[0]['actorDisplayName']);
		$this->assertSame('User One', $result[1]['actorDisplayName']);
		$this->assertTrue($result[0]['isCurrentUser']);
		$this->assertFalse($result[1]['isCurrentUser']);
	}

	public function testCreateNoteCallsCreateWithCorrectParams(): void {
		$user = $this->createUser('testuser', 'Test');
		$comment = $this->createComment('1', 'msg', 'testuser');

		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);

		$this->commentsManager->expects($this->once())
			->method('create')
			->with('users', 'testuser', 'openregister', 'my-uuid')
			->willReturn($comment);
		$this->commentsManager->expects($this->once())->method('save');

		$this->service->createNote(new NoteDraft(objectUuid: 'my-uuid', message: 'msg'));
	}

	/**
	 * A comment mock whose metadata array is actually stored, so a write can be
	 * read back rather than merely observed being attempted.
	 *
	 * @param string $id The comment id.
	 * @param string $message The comment message.
	 * @param string $actorId The author.
	 * @param array|null $metaData The metadata the comment starts with.
	 *
	 * @return IComment&MockObject
	 */
	private function createStatefulComment(string $id, string $message, string $actorId, ?array $metaData = null): IComment&MockObject {
		$comment = $this->createComment($id, $message, $actorId);
		$state = new \ArrayObject(['meta' => $metaData]);
		$comment->method('getMetaData')->willReturnCallback(static fn () => $state['meta']);
		$comment->method('setMetaData')->willReturnCallback(
			static function (?array $written) use ($state, $comment) {
				$state['meta'] = $written;
				return $comment;
			}
		);
		return $comment;
	}

	public function testNoteWithoutTheFlagReadsInternal(): void {
		$comment = $this->createStatefulComment('1', 'Hello', 'admin', null);
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($this->createUser('admin'));

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame(TimelineVisibilityService::INTERNAL, $result[0]['visibility']);
	}

	public function testStoredFlagIsReadBack(): void {
		$comment = $this->createStatefulComment('1', 'Hello', 'admin', ['visibility' => 'public']);
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($this->createUser('admin'));

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $result[0]['visibility']);
	}

	public function testAValueOutsideTheVocabularyReadsInternal(): void {
		$comment = $this->createStatefulComment('1', 'Hello', 'admin', ['visibility' => 'everyone']);
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($this->createUser('admin'));

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame(TimelineVisibilityService::INTERNAL, $result[0]['visibility']);
	}

	public function testCreateNoteDefaultsToInternal(): void {
		$user = $this->createUser('admin');
		$comment = $this->createStatefulComment('1', 'msg', 'admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('create')->willReturn($comment);

		$note = $this->service->createNote(new NoteDraft(objectUuid: 'my-uuid', message: 'msg'));

		$this->assertSame(TimelineVisibilityService::INTERNAL, $note['visibility']);
		$this->assertSame(['visibility' => 'internal'], $comment->getMetaData());
	}

	public function testCreateNoteStoresThePublicFlag(): void {
		$user = $this->createUser('admin');
		$comment = $this->createStatefulComment('1', 'msg', 'admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('create')->willReturn($comment);

		$note = $this->service->createNote(new NoteDraft(objectUuid: 'my-uuid', message: 'msg', visibility: 'public'));

		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $note['visibility']);
	}

	public function testWritingTheFlagKeepsOtherMetadata(): void {
		$user = $this->createUser('admin');
		$comment = $this->createStatefulComment('1', 'msg', 'admin', ['source' => 'berichtenbox']);
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		$this->service->editNote(1, new NoteEdit(message: null, visibility: 'public'));

		$this->assertSame(
			['source' => 'berichtenbox', 'visibility' => 'public'],
			$comment->getMetaData()
		);
	}

	public function testGetNotesForObjectKeepsOnlyThePublicOnes(): void {
		$internal = $this->createStatefulComment('1', 'Internal', 'admin');
		$public = $this->createStatefulComment('2', 'Public', 'admin', ['visibility' => 'public']);
		$this->commentsManager->method('getForObject')->willReturn([$internal, $public]);
		$this->userManager->method('get')->willReturn($this->createUser('admin'));

		$result = $this->service->listNotes(new ObjectNotesQuery(objectUuid: 'obj-uuid', page: new ListQuery(limit: 50, offset: 0), visibility: 'public'));

		$this->assertCount(1, $result);
		$this->assertSame('Public', $result[0]['message']);
	}

	public function testMovingTheFlagDoesNotAskWhoWroteTheNote(): void {
		$user = $this->createUser('supervisor');
		$comment = $this->createStatefulComment('1', 'msg', 'handler');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		$note = $this->service->editNote(1, new NoteEdit(message: null, visibility: 'public'));

		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $note['visibility']);
	}

	public function testAColleagueWithUpdateCannotRewriteAnothersNote(): void {
		$user = $this->createUser('supervisor');
		$comment = $this->createStatefulComment('1', 'msg', 'handler');
		$this->userSession->method('getUser')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		// Nothing may be kept either: a refused edit writes no version.
		$this->versions->expects($this->never())->method('record');

		$this->expectException(NoteEditForbiddenException::class);

		$this->service->editNote(1, new NoteEdit(message: 'rewritten', visibility: 'public', mayManage: false));
	}

	public function testGetNoteReturnsTheFlagItCarries(): void {
		$comment = $this->createStatefulComment('7', 'msg', 'admin', ['visibility' => 'public']);
		$this->commentsManager->method('get')->willReturn($comment);
		$this->userManager->method('get')->willReturn($this->createUser('admin'));

		$note = $this->service->getNote(7);

		$this->assertSame(7, $note['id']);
		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $note['visibility']);
	}

	public function testAnEditKeepsThePreviousTextUnderItsAuthor(): void {
		$user = $this->createUser('a', 'Anna');
		$comment = $this->createStatefulComment('1', 'Applicant called', 'a');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		// The text the note is about to lose, its author and its actor type,
		// kept BEFORE the comment is saved: afterwards it exists nowhere.
		$this->versions->expects($this->once())
			->method('record')
			->with($this->callback(self::noteReading(message: 'Applicant called', actor: 'a')), 'a');
		$comment->expects($this->once())
			->method('setMessage')
			->with('Applicant called, will send documents');
		$this->commentsManager->expects($this->once())->method('save');

		$this->service->editNote(1, new NoteEdit(message: 'Applicant called, will send documents'));
	}

	public function testSomebodyWhoManagesTheObjectMayRewriteAnothersNote(): void {
		$user = $this->createUser('supervisor');
		$comment = $this->createStatefulComment('1', 'msg', 'handler');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		$this->versions->expects($this->once())
			->method('record')
			->with($this->callback(self::noteReading(message: 'msg', actor: 'handler')), 'supervisor');

		$this->service->editNote(1, new NoteEdit(message: 'rewritten', visibility: null, mayManage: true));
	}

	public function testALockedNoteRefusesTheEditAndWritesNoVersion(): void {
		$user = $this->createUser('a');
		$comment = $this->createStatefulComment('1', 'Contact moment', 'a');
		$comment->method('getVerb')->willReturn(NoteService::LOCKED_VERB);
		$this->userSession->method('getUser')->willReturn($user);
		$this->commentsManager->method('get')->willReturn($comment);

		$this->versions->expects($this->never())->method('record');
		$this->commentsManager->expects($this->never())->method('save');

		$this->expectException(NoteLockedException::class);

		$this->service->editNote(1, new NoteEdit(message: 'rewritten', visibility: null, mayManage: true));
	}

	public function testANoteReadCarriesItsEditSummary(): void {
		$comment = $this->createStatefulComment('1', 'Applicant called, will send documents', 'a');
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($this->createUser('a', 'Anna'));
		$this->versions->method('summaries')->willReturn(
			[
				1 => [
					'editedAt' => '2026-09-16T10:00:00+00:00',
					'editedBy' => 'a',
					'editedByDisplayName' => 'Anna',
					'versionCount' => 1,
				],
			]
		);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame(1, $result[0]['versionCount']);
		$this->assertSame('a', $result[0]['editedBy']);
		$this->assertSame('2026-09-16T10:00:00+00:00', $result[0]['editedAt']);
	}

	public function testANoteNobodyEditedReportsNoVersions(): void {
		$comment = $this->createStatefulComment('1', 'Applicant called', 'a');
		$this->commentsManager->method('getForObject')->willReturn([$comment]);
		$this->userManager->method('get')->willReturn($this->createUser('a'));
		$this->versions->method('summaries')->willReturn(
			[
				1 => [
					'editedAt' => null,
					'editedBy' => null,
					'editedByDisplayName' => null,
					'versionCount' => 0,
				],
			]
		);

		$result = $this->service->getNotesForObject('obj-uuid');

		$this->assertSame(0, $result[0]['versionCount']);
		$this->assertNull($result[0]['editedAt']);
		$this->assertFalse($result[0]['locked']);
	}

	public function testDeletingANoteForgetsItsVersions(): void {
		$comment = $this->createComment('5', 'To delete', 'admin');
		$this->commentsManager->method('get')->with('5')->willReturn($comment);

		$this->versions->expects($this->once())->method('forget')->with([5]);

		$this->service->deleteNote(5);
	}

	public function testDeletingAnObjectsNotesForgetsEveryHistoryFirst(): void {
		$first = $this->createComment('1', 'One', 'admin');
		$second = $this->createComment('2', 'Two', 'admin');
		$this->commentsManager->method('getForObject')->willReturn([$first, $second]);

		// Named before the comments go: after deleteCommentsAtObject there is
		// no id left to delete a history by.
		$this->versions->expects($this->once())->method('forget')->with([1, 2]);
		$this->commentsManager->expects($this->once())->method('deleteCommentsAtObject');

		$this->service->deleteNotesForObject('obj-uuid');
	}

	public function testDeletingAnObjectsNotesWalksEveryFullPage(): void {
		$full = [];
		for ($i = 1; $i <= 100; $i++) {
			$full[] = $this->createComment((string) $i, 'Note', 'admin');
		}

		$last = $this->createComment('101', 'Last', 'admin');
		$this->commentsManager->expects($this->exactly(2))
			->method('getForObject')
			->willReturnCallback(static fn (string $type, string $id, int $limit, int $offset): array => match ($offset) {
				0 => $full,
				100 => [$last],
			});

		$this->versions->expects($this->once())->method('forget')->with(range(1, 101));

		$this->service->deleteNotesForObject('obj-uuid');
	}

	public function testAnEditIsAuditedThroughTheHistory(): void {
		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$this->versions->expects($this->once())
			->method('auditEdit')
			->with($object, ['id' => 9, 'versionCount' => 2])
			->willReturn(true);

		$this->assertTrue($this->service->auditEdit($object, ['id' => 9, 'versionCount' => 2]));
	}

	public function testNoteVersionsRefusesANoteThatIsNotThere(): void {
		$this->commentsManager->method('get')
			->willThrowException(new CommentsNotFoundException());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Note not found');

		$this->service->noteVersions(999);
	}

	public function testNoteVersionsReadsTheHistoryNewestFirst(): void {
		$comment = $this->createComment('4', 'Now', 'a');
		$this->commentsManager->method('get')->willReturn($comment);
		$this->versions->method('versions')->with(4)->willReturn(
			[
				['message' => 'Second', 'editedAt' => '2026-09-16T11:00:00+00:00'],
				['message' => 'First', 'editedAt' => '2026-09-16T10:00:00+00:00'],
			]
		);

		$rows = $this->service->noteVersions(4);

		$this->assertCount(2, $rows);
		$this->assertSame('Second', $rows[0]['message']);
	}

	/**
	 * A comment of the given object.
	 *
	 * @param string $objectType The comment's object type.
	 * @param string $objectId   The comment's object id.
	 *
	 * @return IComment
	 */
	private function commentOn(string $objectType, string $objectId): IComment {
		$comment = $this->createMock(IComment::class);
		$comment->method('getObjectType')->willReturn($objectType);
		$comment->method('getObjectId')->willReturn($objectId);
		return $comment;
	}

	public function testRequireNoteOfAcceptsANoteOfTheObject(): void {
		$this->commentsManager->method('get')->willReturn($this->commentOn('openregister', 'uuid-mine'));

		$this->service->requireNoteOf('uuid-mine', 5);
		$this->addToAssertionCount(1);
	}

	public function testRequireNoteOfRefusesANoteOfAnotherObject(): void {
		$this->commentsManager->method('get')->willReturn($this->commentOn('openregister', 'uuid-other'));

		$this->expectExceptionCode(404);
		$this->service->requireNoteOf('uuid-mine', 5);
	}

	public function testRequireNoteOfRefusesACommentOfAnotherApp(): void {
		$this->commentsManager->method('get')->willReturn($this->commentOn('files', 'uuid-mine'));

		$this->expectExceptionCode(404);
		$this->service->requireNoteOf('uuid-mine', 5);
	}

	public function testRequireNoteOfRefusesAnUnknownNote(): void {
		$this->commentsManager->method('get')->willThrowException(new \OCP\Comments\NotFoundException());

		$this->expectExceptionCode(404);
		$this->service->requireNoteOf('uuid-mine', 5);
	}

	/**
	 * A check that the comment still reads as the note before the edit.
	 *
	 * @param string $message The text it still carries.
	 * @param string $actor   The actor it is still attributed to.
	 *
	 * @return \Closure The check.
	 */
	private static function noteReading(string $message, string $actor): \Closure {
		return static fn (IComment $comment): bool => $comment->getMessage() === $message
			&& $comment->getActorId() === $actor
			&& $comment->getActorType() === 'users';
	}
}
