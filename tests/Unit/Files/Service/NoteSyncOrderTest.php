<?php

/**
 * A sync applies the newest source version and records a conflict with a local edit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Files\Service\NoteSourceVersions;
use OCA\OpenRegister\Files\Service\NoteSyncFields;
use OCA\OpenRegister\Files\Service\NoteSyncGuard;
use OCA\OpenRegister\Files\Service\NoteSyncOrder;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\Comments\IComment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
 */
final class NoteSyncOrderTest extends TestCase {

	private function fp(string $text): string {
		return (new NoteSyncOrder())->fingerprint(text: $text);
	}

	/**
	 * A note whose text and metadata live in an array, as a stored comment would.
	 */
	private function note(string $message, array $metaData): IComment&MockObject {
		$state   = new \ArrayObject(['message' => $message, 'meta' => $metaData]);
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('9');
		$comment->method('getActorId')->willReturn('jira-7');
		$comment->method('getMessage')->willReturnCallback(static fn (): string => $state['message']);
		$comment->method('getMetaData')->willReturnCallback(static fn (): array => $state['meta']);
		$comment->method('setMessage')->willReturnCallback(static function (string $text) use ($state, $comment) {
			$state['message'] = $text;
			return $comment;
		});
		$comment->method('setMetaData')->willReturnCallback(static function (?array $meta) use ($state, $comment) {
			$state['meta'] = $meta;
			return $comment;
		});

		return $comment;
	}

	/**
	 * A note synced from source id c-1 at a version, with the text it was synced to.
	 */
	private function synced(string $text, ?string $version, ?string $syncedText=null): IComment&MockObject {
		$link = ['externalId' => 'c-1'];
		if ($version !== null) {
			$link['version'] = $version;
		}

		return $this->note($text, [
			'externalId'                  => 'c-1',
			NoteSyncFields::SOURCE        => $link,
			NoteSyncOrder::SYNCED_TEXT    => $this->fp($syncedText ?? $text),
		]);
	}

	private function draft(string $text, ?string $version): NoteDraft {
		$link = ['externalId' => 'c-1'];
		if ($version !== null) {
			$link['version'] = $version;
		}

		return (new NoteDraft(objectUuid: 'o', message: $text))->withSource(NoteSource::fromArray($link));
	}

	private function guard(int $versionsKept): NoteSyncGuard {
		$locks    = $this->createMock(NoteLockService::class);
		$versions = $this->createMock(NoteVersionService::class);
		$versions->expects($this->exactly($versionsKept))->method('record');

		return new NoteSyncGuard(locks: $locks, versions: $versions);
	}

	public function testANewerVersionRewritesTheNoteAndRemembersTheVersion(): void {
		$note = $this->synced('Old text', '3');

		$this->assertTrue($this->guard(1)->rewrite($note, $this->draft('New text', '4')));

		$meta = $note->getMetaData();
		$this->assertSame('New text', $note->getMessage());
		$this->assertSame('4', $meta[NoteSyncFields::SOURCE]['version']);
		$this->assertSame($this->fp('New text'), $meta[NoteSyncOrder::SYNCED_TEXT]);
		$this->assertArrayNotHasKey(NoteSyncOrder::CONFLICT, $meta);
	}

	public function testAStaleOrRepeatedVersionChangesNothing(): void {
		foreach (['2', '3'] as $version) {
			$note = $this->synced('Current text', '3');

			$this->assertFalse($this->guard(0)->rewrite($note, $this->draft('Older text', $version)));
			$this->assertSame('Current text', $note->getMessage());
			$this->assertSame('3', $note->getMetaData()[NoteSyncFields::SOURCE]['version']);
		}
	}

	public function testAVersionlessSyncAlwaysAppliesAsBefore(): void {
		$this->assertTrue($this->guard(1)->rewrite($this->synced('Old', null), $this->draft('New', '1')));
		$this->assertTrue($this->guard(1)->rewrite($this->synced('Old', '5'), $this->draft('New', null)));
	}

	public function testALocalEditLosesToANewerSourceAndTheConflictIsRecorded(): void {
		$note = $this->synced('Edited here', '3', 'Synced text');

		$this->assertTrue($this->guard(1)->rewrite($note, $this->draft('Source edit', '4')));

		$this->assertSame('Source edit', $note->getMessage());
		$this->assertSame(
			[
				'resolution'      => 'source',
				'previousVersion' => '3',
				'sourceVersion'   => '4',
				'localText'       => $this->fp('Edited here'),
			],
			$note->getMetaData()[NoteSyncOrder::CONFLICT]
		);
	}

	public function testAConflictIsClearedByTheNextCleanSync(): void {
		$note = $this->synced('Edited here', '3', 'Synced text');
		$this->guard(1)->rewrite($note, $this->draft('Source edit', '4'));

		$this->guard(0)->rewrite($note, $this->draft('Source edit', '5'));
		$this->assertArrayHasKey(NoteSyncOrder::CONFLICT, $note->getMetaData());

		$this->guard(1)->rewrite($note, $this->draft('Second source edit', '6'));
		$this->assertArrayNotHasKey(NoteSyncOrder::CONFLICT, $note->getMetaData());
	}

	public function testANoteSyncedBeforeFingerprintsHasNoConflict(): void {
		$note = $this->note('Some text', ['externalId' => 'c-1', NoteSyncFields::SOURCE => ['externalId' => 'c-1', 'version' => '1']]);

		$this->assertTrue($this->guard(1)->rewrite($note, $this->draft('New', '2')));
		$this->assertArrayNotHasKey(NoteSyncOrder::CONFLICT, $note->getMetaData());
	}

	public function testLinkingANoteRemembersItsTextAsSynced(): void {
		$note = $this->note('Adopted text', []);

		(new NoteSyncFields())->link($note, NoteSource::fromArray(['externalId' => 'c-1', 'version' => '2']));

		$this->assertSame($this->fp('Adopted text'), $note->getMetaData()[NoteSyncOrder::SYNCED_TEXT]);
	}

	/**
	 * @return array<string, array{string, string, int}>
	 */
	public static function versions(): array {
		return [
			'numbers'          => ['10', '9', 1],
			'equal numbers'    => ['3', '3.0', 0],
			'times'            => ['2026-12-01T10:00:00+01:00', '2026-12-01T09:30:00Z', -1],
			'text'             => ['rev-b', 'rev-a', 1],
			'a word is text'   => ['now', 'a', 1],
		];
	}

	#[DataProvider('versions')]
	public function testVersionsCompareAsNumbersTimesOrText(string $left, string $right, int $sign): void {
		$this->assertSame($sign, (new NoteSourceVersions())->compare($left, $right) <=> 0);
	}
}
