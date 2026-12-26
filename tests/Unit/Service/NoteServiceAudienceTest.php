<?php

/**
 * A note for named groups: stored, read only by members, kept internal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteServiceBuilder;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityPlatform;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class NoteServiceAudienceTest extends TestCase {
	private ICommentsManager&MockObject $comments;
	private IUserSession&MockObject $session;
	private IGroupManager&MockObject $groups;
	private TimelineVisibilityService $visibility;

	protected function setUp(): void {
		$this->comments = $this->createMock(ICommentsManager::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('rbos');
		$this->session->method('getUser')->willReturn($user);
		$this->visibility = new TimelineVisibilityService(
			new TimelineVisibilityPlatform($this->createMock(SchemaMapper::class), $this->session, $this->createMock(LoggerInterface::class)),
			$this->createMock(PermissionHandler::class),
			$this->createMock(AuditTrailMapper::class)
		);
	}

	private function service(?TimelineAudience $audience, ?IEventDispatcher $events = null): NoteService {
		return (new NoteServiceBuilder())->build(store: new NoteStore(commentsManager: $this->comments, versions: $this->createMock(NoteVersionService::class)),
			context: new NoteContext(accounts: new NoteAccounts(userSession: $this->session, userManager: $this->createMock(IUserManager::class)), timeline: new \OCA\OpenRegister\Files\Service\NoteTimeline(
				visibility: new \OCA\OpenRegister\Notifications\Service\ObjectTimeline($this->visibility, $this->createMock(\Psr\Container\ContainerInterface::class)),
				events: $events,
				audience: $audience
			))
		);
	}

	private function audienceFor(array $readerGroups): TimelineAudience {
		$this->groups->method('getUserGroupIds')->willReturn($readerGroups);

		return new TimelineAudience(userSession: $this->session, groups: $this->groups);
	}

	private function comment(string $id, array $metaData): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn($id);
		$comment->method('getMessage')->willReturn('text '.$id);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn('vtrouw');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-05T08:00:00+00:00'));
		$comment->method('getMetaData')->willReturn($metaData);

		return $comment;
	}

	public function testTheListHoldsANoteForNamedGroupsOnlyForAMember(): void {
		$this->comments->method('getForObject')->willReturn([
			$this->comment('1', ['visibility' => 'internal']),
			$this->comment('2', ['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]),
		]);
		$query = new ObjectNotesQuery(objectUuid: 'case-1', page: new ListQuery(limit: 50, offset: 0));

		$member = $this->service(audience: $this->audienceFor(['vertrouwenspersonen']))->listNotes(query: $query);
		$this->assertSame([1, 2], array_column($member, 'id'));
		$this->assertSame(['vertrouwenspersonen'], $member[1]['audienceGroups']);
		$this->assertSame([], $member[0]['audienceGroups']);
	}

	public function testAReaderOutsideTheGroupsDoesNotSeeTheNote(): void {
		$this->comments->method('getForObject')->willReturn([
			$this->comment('1', ['visibility' => 'internal']),
			$this->comment('2', ['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]),
		]);
		$query = new ObjectNotesQuery(objectUuid: 'case-1', page: new ListQuery(limit: 50, offset: 0));

		// Admin is not membership.
		$handler = $this->service(audience: $this->audienceFor(['admin', 'behandelaars']))->listNotes(query: $query);
		$this->assertSame([1], array_column($handler, 'id'));
	}

	public function testWithoutTheAudienceServiceARestrictedNoteIsReadByNobody(): void {
		$this->comments->method('get')->willReturn($this->comment('2', ['audienceGroups' => ['vertrouwenspersonen']]));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Note not found');
		$this->service(audience: null)->getNote(noteId: 2);
	}

	public function testShowVersionsAndEditAnswerNotFoundOutsideTheGroups(): void {
		$this->comments->method('get')->willReturn($this->comment('2', ['audienceGroups' => ['vertrouwenspersonen']]));
		$service = $this->service(audience: $this->audienceFor(['behandelaars']));

		foreach ([
			fn () => $service->getNote(noteId: 2),
			fn () => $service->noteVersions(noteId: 2),
			fn () => $service->editNote(noteId: 2, edit: new NoteEdit(message: 'changed', visibility: null, mayManage: true)),
		] as $read) {
			try {
				$read();
				$this->fail('A reader outside the groups reached the note');
			} catch (Exception $e) {
				$this->assertSame('Note not found', $e->getMessage());
				$this->assertSame(404, $e->getCode(), 'answered as a missing note, not a bad request');
			}
		}
	}

	private function restrictedNoteOnCase(): void {
		$comment = $this->comment('2', ['audienceGroups' => ['vertrouwenspersonen']]);
		$comment->method('getObjectType')->willReturn('openregister');
		$comment->method('getObjectId')->willReturn('case-1');
		$this->comments->method('get')->willReturn($comment);
	}

	public function testEveryWriteRouteFindsNoNoteOutsideTheGroups(): void {
		$this->restrictedNoteOnCase();

		// Edit, lock, delete, history and a reply all ask requireNoteOf() first.
		$this->expectExceptionCode(404);
		$this->service(audience: $this->audienceFor(['admin', 'behandelaars']))->requireNoteOf(objectUuid: 'case-1', noteId: 2);
	}

	public function testAMemberReachesTheNoteOnEveryWriteRoute(): void {
		$this->restrictedNoteOnCase();

		$this->service(audience: $this->audienceFor(['vertrouwenspersonen']))->requireNoteOf(objectUuid: 'case-1', noteId: 2);
		$this->addToAssertionCount(1);
	}

	public function testARestrictedNoteCannotBeMadePublic(): void {
		$comment = $this->comment('2', ['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]);
		$this->comments->method('get')->willReturn($comment);
		$this->comments->expects($this->never())->method('save');

		$this->expectException(NoteEditForbiddenException::class);
		$this->service(audience: $this->audienceFor(['vertrouwenspersonen']))
			->editNote(noteId: 2, edit: new NoteEdit(message: null, visibility: 'public', mayManage: true));
	}

	public function testANewNoteStoresItsGroupsAndAnnouncesThem(): void {
		$stored = [];
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('7');
		$comment->method('getActorId')->willReturn('vtrouw');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime());
		$comment->method('setMetaData')->willReturnCallback(function (array $meta) use (&$stored, $comment) {
			$stored = $meta;

			return $comment;
		});
		$comment->method('getMetaData')->willReturnCallback(function () use (&$stored) {
			return $stored;
		});
		$this->comments->method('create')->willReturn($comment);
		$events = $this->createMock(IEventDispatcher::class);
		$announced = null;
		$events->method('dispatchTyped')->willReturnCallback(function ($event) use (&$announced) {
			$announced = $event;
		});

		$note = $this->service(audience: $this->audienceFor(['vertrouwenspersonen']), events: $events)->postNote(
			draft: new NoteDraft(objectUuid: 'case-1', message: 'Gesprek', visibility: 'internal', audienceGroups: ['vertrouwenspersonen']),
			author: new NoteAuthor(type: 'users', id: 'vtrouw')
		);

		$this->assertSame(['vertrouwenspersonen'], $stored['audienceGroups']);
		$this->assertSame(['vertrouwenspersonen'], $note['audienceGroups']);
		$this->assertInstanceOf(ObjectNoteAddedEvent::class, $announced);
		$this->assertSame(['vertrouwenspersonen'], $announced->getAudienceGroups());
	}

	public function testANoteForNamedGroupsIsNeverPublic(): void {
		$comment = $this->createMock(IComment::class);
		$this->comments->method('create')->willReturn($comment);
		$this->comments->expects($this->never())->method('save');

		$this->expectException(InvalidArgumentException::class);
		$this->service(audience: $this->audienceFor(['vertrouwenspersonen']))->postNote(
			draft: new NoteDraft(objectUuid: 'case-1', message: 'Gesprek', visibility: 'public', audienceGroups: ['vertrouwenspersonen']),
			author: new NoteAuthor(type: 'users', id: 'vtrouw')
		);
	}

	public function testAReplyWhoseParentVanishesBeforeItsGroupsAreReadHasNoGroups(): void {
		$parent = $this->comment('5', ['visibility' => 'internal', 'audienceGroups' => ['vertrouwenspersonen']]);
		$parent->method('getObjectType')->willReturn('openregister');
		$parent->method('getObjectId')->willReturn('case-1');
		$calls = 0;
		$this->comments->method('get')->with('5')->willReturnCallback(
			function () use ($parent, &$calls): IComment {
				$calls++;
				if ($calls > 1) {
					throw new \OCP\Comments\NotFoundException('deleted meanwhile');
				}

				return $parent;
			}
		);
		$stored = [];
		$reply = $this->createMock(IComment::class);
		$reply->method('getId')->willReturn('6');
		$reply->method('getActorId')->willReturn('vtrouw');
		$reply->method('getCreationDateTime')->willReturn(new \DateTime());
		$reply->method('setMetaData')->willReturnCallback(function (array $meta) use (&$stored, $reply) {
			$stored = $meta;

			return $reply;
		});
		$reply->method('getMetaData')->willReturnCallback(function () use (&$stored) {
			return $stored;
		});
		$this->comments->method('create')->willReturn($reply);
		$this->comments->expects($this->once())->method('save')->with($reply);

		$note = $this->service(audience: $this->audienceFor(['vertrouwenspersonen']))->postNote(
			draft: new NoteDraft(objectUuid: 'case-1', message: 'Antwoord', visibility: 'public', parentId: 5),
			author: new NoteAuthor(type: 'users', id: 'vtrouw')
		);

		$this->assertSame(2, $calls);
		$this->assertArrayNotHasKey('audienceGroups', $stored);
		$this->assertSame('internal', $stored['visibility']);
		$this->assertSame([], $note['audienceGroups']);
	}
}
