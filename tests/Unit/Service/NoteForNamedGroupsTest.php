<?php

/**
 * Unit tests for a note written for named groups: it is stored with its
 * groups, a reply inherits them, a reader outside them neither lists nor
 * reaches it (admin is not membership), and it cannot be made public.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/a-timeline-entry-for-named-groups-only/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NoteForNamedGroupsCannotBePublicException;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityPlatform;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class NoteForNamedGroupsTest extends TestCase {

	private const OBJECT = 'case-1';

	private ICommentsManager&MockObject $comments;

	private IUserSession&MockObject $session;

	private NoteService $service;

	/**
	 * The stored comments by id: metadata and parent.
	 *
	 * @var array<string, IComment&MockObject>
	 */
	private array $stored = [];

	/**
	 * Group ids per user.
	 *
	 * @var array<string, list<string>>
	 */
	private array $memberships = [
		'vtrouw' => ['vertrouwenspersonen', 'admin'],
		'rbos' => ['admin', 'behandelaars'],
	];

	protected function setUp(): void {
		parent::setUp();
		$this->comments = $this->createMock(ICommentsManager::class);
		$this->session = $this->createMock(IUserSession::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturnCallback(fn (IUser $user): array => ($this->memberships[$user->getUID()] ?? []));
		$versions = $this->createMock(NoteVersionService::class);
		$versions->method('summaries')->willReturn([]);

		$this->comments->method('get')->willReturnCallback(
			function (string $id): IComment {
				if (isset($this->stored[$id]) === false) {
					throw new \OCP\Comments\NotFoundException();
				}

				return $this->stored[$id];
			}
		);
		$this->comments->method('create')->willReturnCallback(fn (): IComment => $this->comment(id: (string) (count($this->stored) + 1)));
		$this->comments->method('save')->willReturnCallback(
			function (IComment $comment): bool {
				$this->stored[(string) $comment->getId()] = $comment;
				return true;
			}
		);
		$this->comments->method('getForObject')->willReturnCallback(fn (): array => array_values($this->stored));

		$this->service = new NoteService(
			commentsManager: $this->comments,
			accounts: new NoteAccounts(userSession: $this->session, userManager: $users),
			visibility: new TimelineVisibilityService(
				new TimelineVisibilityPlatform($this->createMock(SchemaMapper::class), $this->session, $this->createMock(LoggerInterface::class), $groups),
				$this->createMock(PermissionHandler::class),
				$this->createMock(AuditTrailMapper::class)
			),
			versions: $versions
		);
	}//end setUp()

	/**
	 * A comment double that keeps what is written onto it.
	 *
	 * @param string $id The comment id.
	 *
	 * @return IComment&MockObject
	 */
	private function comment(string $id): IComment&MockObject {
		$state = ['meta' => null, 'message' => '', 'parent' => '0'];
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn($id);
		$comment->method('getObjectType')->willReturn('openregister');
		$comment->method('getObjectId')->willReturn(self::OBJECT);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn('vtrouw');
		$comment->method('getVerb')->willReturn('comment');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-05T10:00:00+00:00'));
		$comment->method('getChildrenCount')->willReturn(0);
		$comment->method('getMetaData')->willReturnCallback(static function () use (&$state): ?array {
			return $state['meta'];
		});
		$comment->method('setMetaData')->willReturnCallback(static function (?array $meta) use (&$state, $comment): IComment {
			$state['meta'] = $meta;
			return $comment;
		});
		$comment->method('getMessage')->willReturnCallback(static function () use (&$state): string {
			return $state['message'];
		});
		$comment->method('setMessage')->willReturnCallback(static function (string $message) use (&$state, $comment): IComment {
			$state['message'] = $message;
			return $comment;
		});
		$comment->method('getParentId')->willReturnCallback(static function () use (&$state): string {
			return $state['parent'];
		});
		$comment->method('setParentId')->willReturnCallback(static function (string $parent) use (&$state, $comment): IComment {
			$state['parent'] = $parent;
			return $comment;
		});

		return $comment;
	}//end comment()

	private function signIn(?string $uid): void {
		if ($uid === null) {
			$this->session->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	private function writeForCustodians(): array {
		return $this->service->createNote(
			draft: new NoteDraft(objectUuid: self::OBJECT, message: 'Melder is bekend.', audienceGroups: ['vertrouwenspersonen'])
		);
	}//end writeForCustodians()

	private function list(): array {
		return $this->service->listNotes(query: new ObjectNotesQuery(objectUuid: self::OBJECT, page: new ListQuery(limit: 50, offset: 0)));
	}//end list()

	public function testTheNoteIsStoredWithItsGroups(): void {
		$this->signIn(uid: 'vtrouw');

		$note = $this->writeForCustodians();

		$this->assertSame(['vertrouwenspersonen'], $note['audienceGroups']);
		$this->assertSame(['vertrouwenspersonen'], $this->stored['1']->getMetaData()['audienceGroups']);
		$this->assertSame('internal', $note['visibility']);
	}

	public function testAMemberListsItAndReachesIt(): void {
		$this->signIn(uid: 'vtrouw');
		$this->writeForCustodians();

		$this->assertCount(1, $this->list());
		$this->service->requireNoteOf(objectUuid: self::OBJECT, noteId: 1);
	}

	public function testAnAdminOutsideTheGroupsNeitherListsNorReachesIt(): void {
		$this->signIn(uid: 'rbos');
		$this->stored['1'] = $this->comment(id: '1');
		$this->stored['1']->setMetaData(['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]);
		$this->stored['2'] = $this->comment(id: '2');
		$this->stored['2']->setMetaData(['visibility' => 'internal']);

		$listed = $this->list();

		$this->assertSame([2], array_column($listed, 'id'), 'only the note for every reader is listed');
		$this->expectExceptionCode(404);
		$this->service->requireNoteOf(objectUuid: self::OBJECT, noteId: 1);
	}

	public function testWithoutASessionARestrictedNoteIsNotListed(): void {
		$this->signIn(uid: null);
		$this->stored['1'] = $this->comment(id: '1');
		$this->stored['1']->setMetaData(['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]);

		$this->assertSame([], $this->list());
	}

	public function testAReplyInheritsTheGroups(): void {
		$this->signIn(uid: 'vtrouw');
		$this->writeForCustodians();

		$reply = $this->service->createNote(draft: new NoteDraft(objectUuid: self::OBJECT, message: 'Gesprek gepland.', parentId: 1));

		$this->assertSame(['vertrouwenspersonen'], $reply['audienceGroups']);
	}

	public function testANoteForEveryReaderNamesNoGroups(): void {
		$this->signIn(uid: 'rbos');

		$note = $this->service->createNote(draft: new NoteDraft(objectUuid: self::OBJECT, message: 'Gebeld.'));

		$this->assertSame([], $note['audienceGroups']);
		$this->assertArrayNotHasKey('audienceGroups', $this->stored['1']->getMetaData());
	}

	public function testItCannotBeMadePublic(): void {
		$this->signIn(uid: 'vtrouw');
		$this->writeForCustodians();

		$this->expectException(NoteForNamedGroupsCannotBePublicException::class);
		$this->service->editNote(noteId: 1, edit: new NoteEdit(message: null, visibility: 'public', mayManage: true));
	}

	public function testItsTextCanStillBeEditedInternally(): void {
		$this->signIn(uid: 'vtrouw');
		$this->writeForCustodians();

		$note = $this->service->editNote(noteId: 1, edit: new NoteEdit(message: 'Melder is bekend bij ons.', visibility: 'internal', mayManage: true));

		$this->assertSame(['vertrouwenspersonen'], $note['audienceGroups']);
	}
}//end class
