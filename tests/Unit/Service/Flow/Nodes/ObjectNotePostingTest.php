<?php

/**
 * Direct tests for ObjectNotePosting: creating, deduplicating and syncing a flow's note on an
 * object, in write and in simulate mode.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNotePosting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNotePosting::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor::class)]
class ObjectNotePostingTest extends TestCase {

	private const UUID = 'a1b2c3d4-0000-4000-8000-000000000001';

	public function testANewNoteIsPostedWithItsExternalId(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([]);
		$notes->expects($this->once())->method('postNote')
			->with($this->callback(static fn (NoteDraft $draft): bool => $draft->objectUuid === self::UUID && $draft->message === 'Hello'))
			->willReturn(['id' => 41]);

		$result = (new ObjectNotePosting(notes: $notes))->post(note: self::note(), author: self::author());

		$this->assertSame(['outcome' => 'created', 'noteId' => 41], $result);
	}//end testANewNoteIsPostedWithItsExternalId()

	public function testSimulateWritesNothing(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([]);
		$notes->expects($this->never())->method('postNote');

		$result = (new ObjectNotePosting(notes: $notes, mode: ObjectNotePosting::SIMULATE))->post(note: self::note(), author: self::author());

		$this->assertSame(['outcome' => 'created', 'noteId' => 0], $result);
	}//end testSimulateWritesNothing()

	public function testAMessageAlreadyPresentIsNotPostedAgainOnceForEachCopy(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([['id' => 5, 'message' => 'Hello']]);
		$notes->expects($this->once())->method('postNote')->willReturn(['id' => 6]);

		$posting = new ObjectNotePosting(notes: $notes);
		$note    = self::note(['dedupe' => 'message', 'externalId' => null]);

		$this->assertSame(['outcome' => 'present', 'noteId' => null], $posting->post(note: $note, author: self::author()));
		$this->assertSame(['outcome' => 'created', 'noteId' => 6], $posting->post(note: $note, author: self::author()));
	}//end testAMessageAlreadyPresentIsNotPostedAgainOnceForEachCopy()

	public function testAKnownExternalIdIsSyncedWhenAsked(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([['id' => 9, 'message' => 'Old', 'externalId' => 'ext-1']]);
		$notes->expects($this->never())->method('postNote');
		$notes->expects($this->once())->method('syncNote')->with(9, $this->isInstanceOf(NoteDraft::class))->willReturn(['synced' => true]);

		$result = (new ObjectNotePosting(notes: $notes))->post(note: self::note(['dedupe' => 'externalId', 'sync' => true]), author: self::author());

		$this->assertSame(['outcome' => 'updated', 'noteId' => 9], $result);
	}//end testAKnownExternalIdIsSyncedWhenAsked()

	public function testAKnownExternalIdWithoutSyncIsPresent(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([['id' => 9, 'message' => 'Old', 'externalId' => 'ext-1']]);
		$notes->expects($this->never())->method('syncNote');

		$result = (new ObjectNotePosting(notes: $notes))->post(note: self::note(['dedupe' => 'externalId']), author: self::author());

		$this->assertSame(['outcome' => 'present', 'noteId' => null], $result);
	}//end testAKnownExternalIdWithoutSyncIsPresent()

	public function testOneUnlinkedNoteWithTheSameTextIsAdoptedAndLinked(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([['id' => 12, 'message' => 'Hello']]);
		$notes->expects($this->never())->method('postNote');
		$notes->expects($this->never())->method('syncNote');
		$notes->expects($this->once())->method('linkNote')->with(12, $this->anything());

		$result = (new ObjectNotePosting(notes: $notes))->post(note: self::note(['adopt' => true]), author: self::author());

		$this->assertSame(['outcome' => 'adopted', 'noteId' => 12], $result);
	}//end testOneUnlinkedNoteWithTheSameTextIsAdoptedAndLinked()

	public function testTwoMatchesAreAmbiguousAndNoMatchUnderOnlyIsUnmatched(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturnCallback(
			static fn ($query): array => $query->objectUuid === self::UUID
				? [['id' => 1, 'message' => 'Hello'], ['id' => 2, 'message' => 'Hello']]
				: []
		);
		$notes->expects($this->never())->method('linkNote');
		$notes->expects($this->never())->method('postNote');

		$posting = new ObjectNotePosting(notes: $notes);

		$this->assertSame(['outcome' => 'ambiguous', 'noteId' => null], $posting->post(note: self::note(['adopt' => true]), author: self::author()));
		$this->assertSame(
			['outcome' => 'unmatched', 'noteId' => null],
			$posting->post(note: self::note(['adopt' => 'only', 'uuid' => 'a1b2c3d4-0000-4000-8000-000000000002']), author: self::author())
		);
	}//end testTwoMatchesAreAmbiguousAndNoMatchUnderOnlyIsUnmatched()

	/**
	 * A note as the flow node hands it over, with the given fields replaced.
	 *
	 * @param array<string,mixed> $extra Fields to add or replace.
	 *
	 * @return array<string,mixed>
	 */
	private static function note(array $extra = []): array {
		return array_replace(
			['uuid' => self::UUID, 'message' => 'Hello', 'visibility' => null, 'externalId' => 'ext-1', 'dedupe' => 'none'],
			$extra
		);
	}//end note()

	/**
	 * The author closure the posting calls when it writes.
	 *
	 * @return \Closure
	 */
	private static function author(): \Closure {
		return static fn (): NoteAuthor => new NoteAuthor(type: 'user', id: 'admin');
	}//end author()
}//end class
