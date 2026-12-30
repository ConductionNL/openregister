<?php

/**
 * The sync guard accepts a note a step owns by its own id, and still refuses a note without one.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use Exception;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteSyncGuard;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests NoteSyncGuard::assertSyncable() with the self id `dedupe: noteId` marks a note with.
 */
#[CoversClass(NoteSyncGuard::class)]
class NoteSyncGuardOwnedNoteTest extends TestCase {

	/**
	 * The guard over a stored note with the given metadata.
	 *
	 * @param array<string, mixed> $metadata The note's stored metadata.
	 *
	 * @return array{0: NoteSyncGuard, 1: IComment} The guard and the note.
	 */
	private function guardFor(array $metadata): array {
		$comment = $this->createMock(IComment::class);
		$comment->method('getMetaData')->willReturn($metadata);
		$comment->method('getId')->willReturn('5');

		$locks = $this->createMock(NoteLockService::class);
		$locks->method('isLocked')->willReturn(false);

		return [new NoteSyncGuard($locks, $this->createMock(NoteVersionService::class)), $comment];
	}//end guardFor()

	/**
	 * A note marked with its own id is rewritten by a draft that names that id.
	 *
	 * @return void
	 */
	public function testANoteMarkedWithItsOwnIdMayBeSynced(): void {
		[$guard, $comment] = $this->guardFor(['externalId' => 'note:5']);
		$this->expectNotToPerformAssertions();

		$guard->assertSyncable($comment, (new NoteDraft(objectUuid: 'case-1', message: 'Edited'))->withExternalId('note:5'));
	}//end testANoteMarkedWithItsOwnIdMayBeSynced()

	/**
	 * A note without any id, as a person writes it, is never rewritten by a sync.
	 *
	 * @return void
	 */
	public function testANoteWithoutAnIdIsRefused(): void {
		[$guard, $comment] = $this->guardFor([]);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(409);
		$guard->assertSyncable($comment, (new NoteDraft(objectUuid: 'case-1', message: 'Edited'))->withExternalId('note:5'));
	}//end testANoteWithoutAnIdIsRefused()

	/**
	 * A draft that names another note's id is refused.
	 *
	 * @return void
	 */
	public function testADraftNamingAnotherNoteIsRefused(): void {
		[$guard, $comment] = $this->guardFor(['externalId' => 'note:5']);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(409);
		$guard->assertSyncable($comment, (new NoteDraft(objectUuid: 'case-1', message: 'Edited'))->withExternalId('note:6'));
	}//end testADraftNamingAnotherNoteIsRefused()
}//end class
