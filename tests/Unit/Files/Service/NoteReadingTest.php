<?php

/**
 * NoteReading lists, reads, counts and sweeps the notes on an object with the reader's audience.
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
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteComments;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteReading;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class NoteReadingTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;
	private NoteVersionService&MockObject $versions;
	private AudienceGroupCheckInterface&MockObject $audience;
	private NoteReading $reading;

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
		$this->versions = $this->createMock(NoteVersionService::class);
		$this->versions->method('summaries')->willReturn([]);
		$this->audience = $this->createMock(AudienceGroupCheckInterface::class);
		$this->audience->method('mayReadGroups')->willReturnCallback(
			static fn (array $audience): bool => in_array('staff', $audience, true)
		);

		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturn('internal');
		$visibility->method('filterRows')->willReturnArgument(0);

		$this->reading = new NoteReading(
			comments: new NoteComments(
				store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->versions),
				context: new NoteContext(
					accounts: new NoteAccounts(
						userSession: $this->createMock(IUserSession::class),
						userManager: $this->createMock(IUserManager::class)
					),
					timeline: new NoteTimeline(visibility: $visibility, audience: $this->audience)
				)
			)
		);
	}

	private function comment(int $id, array $audience = [], string $objectId = 'obj-1'): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn((string)$id);
		$comment->method('getMessage')->willReturn('Note '.$id);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn('anna');
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-01T10:00:00+00:00'));
		$comment->method('getMetaData')->willReturn(['audienceGroups' => $audience]);
		$comment->method('getObjectType')->willReturn('openregister');
		$comment->method('getObjectId')->willReturn($objectId);

		return $comment;
	}

	public function testAListLeavesOutNotesForGroupsTheReaderIsNotIn(): void {
		$this->commentsManager->expects($this->once())->method('getForObject')
			->with('openregister', 'obj-1', 10, 20)
			->willReturn([$this->comment(1), $this->comment(2, ['legal']), $this->comment(3, ['staff'])]);

		$notes = $this->reading->listNotes(new ObjectNotesQuery(objectUuid: 'obj-1', page: new ListQuery(limit: 10, offset: 20)));

		$this->assertSame([1, 3], array_column($notes, 'id'));
	}

	public function testGetNoteGivesTheShapedNoteAndHidesARestrictedOneAs404(): void {
		$this->commentsManager->method('get')->willReturnCallback(
			fn (string $id): IComment => ($id === '1') ? $this->comment(1) : $this->comment(2, ['legal'])
		);

		$this->assertSame('Note 1', $this->reading->getNote(1)['message']);

		$this->expectExceptionCode(404);
		$this->reading->getNote(2);
	}

	public function testAMissingNoteKeepsThePlainNotFoundOfTheReadEndpoints(): void {
		$this->commentsManager->method('get')->willThrowException(new CommentsNotFoundException());

		try {
			$this->reading->getNote(9);
			$this->fail('A missing note must be refused');
		} catch (Exception $e) {
			$this->assertSame('Note not found', $e->getMessage());
			$this->assertSame(0, $e->getCode());
		}
	}

	public function testNoteVersionsComeFromTheVersionStoreForAReadableNote(): void {
		$this->commentsManager->method('get')->willReturn($this->comment(1, ['staff']));
		$this->versions->method('versions')->with(1)->willReturn([['version' => 1]]);

		$this->assertSame([['version' => 1]], $this->reading->noteVersions(1));
	}

	public function testANoteOfAnotherObjectIsRefusedAs404(): void {
		$this->commentsManager->method('get')->willReturn($this->comment(1, [], 'obj-2'));

		$this->expectExceptionCode(404);
		$this->reading->requireNoteOf('obj-1', 1);
	}

	public function testARestrictedNoteOfTheObjectIsRefusedAs404AndAReadableOnePasses(): void {
		$this->commentsManager->method('get')->willReturnCallback(
			fn (string $id): IComment => ($id === '1') ? $this->comment(1, ['staff']) : $this->comment(2, ['legal'])
		);

		$this->reading->requireNoteOf('obj-1', 1);
		$this->expectExceptionCode(404);
		$this->reading->requireNoteOf('obj-1', 2);
	}

	public function testTheCountIsAskedOfTheCommentsManager(): void {
		$this->commentsManager->method('getNumberOfCommentsForObject')->with('openregister', 'obj-1')->willReturn(4);

		$this->assertSame(4, $this->reading->countNotesForObject('obj-1'));
	}

	public function testDeletingForgetsEveryNoteHistoryBeforeTheNotesGo(): void {
		$firstPage = array_map(fn (int $id): IComment => $this->comment($id), range(1, 100));
		$this->commentsManager->method('getForObject')->willReturnOnConsecutiveCalls($firstPage, [$this->comment(101)]);
		$order = [];
		$this->versions->expects($this->once())->method('forget')->with(range(1, 101))
			->willReturnCallback(static function () use (&$order): int {
				$order[] = 'forget';
				return 101;
			});
		$this->commentsManager->expects($this->once())->method('deleteCommentsAtObject')->with('openregister', 'obj-1')
			->willReturnCallback(static function () use (&$order): bool {
				$order[] = 'delete';
				return true;
			});

		$this->reading->deleteNotesForObject('obj-1');

		$this->assertSame(['forget', 'delete'], $order);
	}
}
