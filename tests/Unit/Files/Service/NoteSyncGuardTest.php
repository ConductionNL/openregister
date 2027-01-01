<?php

/**
 * Unit tests for NoteSyncGuard: a sync rewrites only a note linked to its own source
 * that is not locked, and keeps the old text as a version.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteSyncGuard;
use OCA\OpenRegister\Files\Service\NoteSyncOrder;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Files\Service\NoteSyncGuard::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteSyncOrder::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft::class)]
final class NoteSyncGuardTest extends TestCase {

	/** @var array<string, mixed> */
	private array $metaData = [];

	/**
	 * The note's current text.
	 *
	 * @var string
	 */
	private string $message = '';

	/** @var list<array{0: string, 1: string}> Versions recorded: [old text, edited by]. */
	private array $versions = [];

	/**
	 * A note whose metadata and text the guard can read and change.
	 *
	 * @param string      $message    The note's text.
	 * @param string|null $externalId The source id the note is linked to, null for a note written here.
	 *
	 * @return IComment The note.
	 */
	private function note(string $message, ?string $externalId): IComment {
		$this->message = $message;
		$this->metaData = [];
		if ($externalId !== null) {
			$this->metaData['externalId'] = $externalId;
		}

		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('42');
		$comment->method('getActorId')->willReturn('anna');
		$comment->method('getMetaData')->willReturnCallback(fn (): array => $this->metaData);
		$comment->method('setMetaData')->willReturnCallback(function (?array $metaData) use ($comment): IComment {
			$this->metaData = ($metaData ?? []);
			return $comment;
		});
		$comment->method('getMessage')->willReturnCallback(fn (): string => $this->message);
		$comment->method('setMessage')->willReturnCallback(function (string $message) use ($comment): IComment {
			$this->message = $message;
			return $comment;
		});

		return $comment;
	}//end note()

	/**
	 * The guard, with the note locked or not.
	 *
	 * @param bool $locked Whether the lock service reports the note locked.
	 *
	 * @return NoteSyncGuard The guard.
	 */
	private function guard(bool $locked = false): NoteSyncGuard {
		$this->versions = [];
		$locks = $this->createMock(NoteLockService::class);
		$locks->method('isLocked')->willReturn($locked);
		$versions = $this->createMock(NoteVersionService::class);
		$versions->method('record')->willReturnCallback(function (IComment $previous, string $editedBy): void {
			$this->versions[] = [(string)$previous->getMessage(), $editedBy];
		});

		return new NoteSyncGuard($locks, $versions);
	}//end guard()

	private static function draft(string $message, string $externalId = 'crm-7'): NoteDraft {
		return (new NoteDraft(objectUuid: 'obj-1', message: $message))->withExternalId($externalId);
	}//end draft()

	public function testASyncRewritesItsOwnNoteAndKeepsTheOldTextAsAVersion(): void {
		$note = $this->note('Called the client', 'crm-7');

		$rewritten = $this->guard()->rewrite($note, self::draft('Called the client twice'));

		$this->assertTrue($rewritten);
		$this->assertSame('Called the client twice', $this->message);
		$this->assertSame([['Called the client', 'anna']], $this->versions, 'the old text is a version by the note\'s author');
		$this->assertSame((new NoteSyncOrder())->fingerprint('Called the client twice'), $this->metaData[NoteSyncOrder::SYNCED_TEXT]);
	}//end testASyncRewritesItsOwnNoteAndKeepsTheOldTextAsAVersion()

	public function testTheSameTextChangesNothing(): void {
		$note = $this->note('Called the client', 'crm-7');

		$this->assertFalse($this->guard()->rewrite($note, self::draft('Called the client')));
		$this->assertSame([], $this->versions);
		$this->assertSame(['externalId' => 'crm-7'], $this->metaData);
	}//end testTheSameTextChangesNothing()

	public function testANoteOfAnotherSourceIsRefused(): void {
		$note = $this->note('Called the client', 'crm-8');

		try {
			$this->guard()->rewrite($note, self::draft('Overwritten'));
			$this->fail('a note of another source must be refused');
		} catch (Exception $e) {
			$this->assertSame(409, $e->getCode());
			$this->assertSame('Called the client', $this->message);
		}
	}//end testANoteOfAnotherSourceIsRefused()

	public function testANoteWrittenHereIsRefused(): void {
		$this->expectExceptionCode(409);
		$this->guard()->assertSyncable($this->note('Mine', null), self::draft('Overwritten'));
	}//end testANoteWrittenHereIsRefused()

	public function testALockedNoteIsRefused(): void {
		$note = $this->note('Called the client', 'crm-7');

		try {
			$this->guard(locked: true)->rewrite($note, self::draft('Overwritten'));
			$this->fail('a locked note must be refused');
		} catch (NoteLockedException) {
			$this->assertSame('Called the client', $this->message);
			$this->assertSame([], $this->versions);
		}
	}//end testALockedNoteIsRefused()
}//end class
