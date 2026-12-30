<?php

/**
 * Unit tests for NoteObjectSweep and NoteTimeline::mayReadNote().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

use OCA\OpenRegister\Files\Service\NoteObjectSweep;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use PHPUnit\Framework\TestCase;

/**
 * The sweep names every note on an object; the timeline decides who reads a restricted note.
 */
class NoteObjectSweepTest extends TestCase {

	/**
	 * Comments with the given ids.
	 *
	 * @param int $first The first id.
	 * @param int $count How many.
	 *
	 * @return list<IComment> The comments.
	 */
	private function comments(int $first, int $count): array {
		$comments = [];
		for ($id = $first; $id < ($first + $count); $id++) {
			$comment = $this->createMock(IComment::class);
			$comment->method('getId')->willReturn((string) $id);
			$comments[] = $comment;
		}

		return $comments;
	}//end comments()

	/**
	 * A full page is followed by the next, until a page comes back short.
	 *
	 * @return void
	 */
	public function testEveryPageIsWalked(): void {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->exactly(2))->method('getForObject')->willReturnCallback(
			function (string $type, string $uuid, int $limit, int $offset): array {
				$this->assertSame(NoteService::OBJECT_TYPE, $type);
				$this->assertSame('obj-1', $uuid);
				$this->assertSame(100, $limit);
				return $offset === 0 ? $this->comments(1, 100) : $this->comments(101, 3);
			}
		);

		$ids = (new NoteObjectSweep(commentsManager: $manager))->noteIds(objectUuid: 'obj-1');

		$this->assertCount(103, $ids);
		$this->assertSame(1, $ids[0]);
		$this->assertSame(103, $ids[102]);
	}//end testEveryPageIsWalked()

	/**
	 * An object without notes names none.
	 *
	 * @return void
	 */
	public function testObjectWithoutNotesNamesNone(): void {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->once())->method('getForObject')->willReturn([]);

		$this->assertSame([], (new NoteObjectSweep(commentsManager: $manager))->noteIds(objectUuid: 'obj-2'));
	}//end testObjectWithoutNotesNamesNone()

	/**
	 * A note without groups is read by anyone; a restricted one only by a member, and by nobody without the check.
	 *
	 * @return void
	 */
	public function testRestrictedNoteNeedsAMember(): void {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$member = $this->createMock(AudienceGroupCheckInterface::class);
		$member->method('mayReadGroups')->willReturnCallback(fn (array $groups): bool => $groups === ['legal']);

		$withCheck = new NoteTimeline(visibility: $visibility, audience: $member);
		$withoutCheck = new NoteTimeline(visibility: $visibility);

		$this->assertTrue($withoutCheck->mayReadNote(note: []));
		$this->assertTrue($withoutCheck->mayReadNote(note: ['audienceGroups' => []]));
		$this->assertFalse($withoutCheck->mayReadNote(note: ['audienceGroups' => ['legal']]));
		$this->assertTrue($withCheck->mayReadNote(note: ['audienceGroups' => ['legal']]));
		$this->assertFalse($withCheck->mayReadNote(note: ['audienceGroups' => ['finance']]));
	}//end testRestrictedNoteNeedsAMember()
}//end class
