<?php

/**
 * The sync fields of a note: source link, external author name and creation time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\NoteSyncFields;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\Comments\IComment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteSyncFieldsTest extends TestCase {

	private ?DateTime $created = null;

	private function comment(string $actorType, ?array $metaData): IComment&MockObject {
		$state   = new \ArrayObject(['meta' => $metaData]);
		$comment = $this->createMock(IComment::class);
		$comment->method('getActorType')->willReturn($actorType);
		$comment->method('getMetaData')->willReturnCallback(static fn () => $state['meta']);
		$comment->method('setMetaData')->willReturnCallback(static function (?array $written) use ($state, $comment) {
			$state['meta'] = $written;
			return $comment;
		});
		$comment->method('setCreationDateTime')->willReturnCallback(function (DateTime $time) use ($comment) {
			$this->created = $time;
			return $comment;
		});

		return $comment;
	}

	public function testASourceLinkNameAndTimeAreWrittenAndKeepOtherMetadata(): void {
		$comment = $this->comment(NoteAuthor::EXTERNAL, ['visibility' => 'public']);
		$source  = NoteSource::fromArray(['system' => 'tracker', 'externalId' => 'c-1', 'url' => 'https://tracker.example/c-1', 'version' => '3']);
		$draft   = (new NoteDraft(objectUuid: 'o', message: 'Hi'))->withSource($source)
			->withAuthorName(' Jane Doe (tracker) ')->withCreatedAt(new DateTimeImmutable('2024-03-01T09:30:00+00:00'));

		(new NoteSyncFields())->apply($comment, $draft);

		$meta = $comment->getMetaData();
		$this->assertSame('public', $meta['visibility']);
		$this->assertSame('Jane Doe (tracker)', $meta['actorDisplayName']);
		$this->assertSame('2024-03-01T09:30:00+00:00', $this->created?->format('c'));
		$this->assertSame(
			['sourceLink' => ['system' => 'tracker', 'externalId' => 'c-1', 'url' => 'https://tracker.example/c-1', 'version' => '3'], 'isExternal' => true],
			(new NoteSyncFields())->field($comment)
		);
		$this->assertSame('Jane Doe (tracker)', (new NoteSyncFields())->authorName($comment));
	}

	public function testANoteWrittenHereGetsNoSyncFields(): void {
		$comment = $this->comment('users', null);

		(new NoteSyncFields())->apply($comment, new NoteDraft(objectUuid: 'o', message: 'Hi'));

		$this->assertNull($this->created);
		$this->assertSame([], (new NoteSyncFields())->field($comment));
		$this->assertNull((new NoteSyncFields())->authorName($comment));
	}

	public function testALinkMarkedDeletedAtTheSourceIsReadAsSourceDeleted(): void {
		$link = ['externalId' => 'c-1', 'metadata' => ['sourceDeleted' => 'true']];

		$this->assertSame(
			['sourceLink' => $link, 'sourceDeleted' => true],
			(new NoteSyncFields())->field($this->comment('users', ['sourceLink' => $link]))
		);
	}

	public function testAnOlderStringUnderSourceIsNoLink(): void {
		$this->assertSame([], (new NoteSyncFields())->field($this->comment('users', ['source' => 'berichtenbox', 'sourceLink' => 'x'])));
	}

	public function testALinkNeedsASystemOrAnId(): void {
		$this->assertNull(NoteSource::fromArray(['url' => 'https://x.example', 'version' => '1']));
		$this->assertNull(NoteSource::fromArray(['system' => ['not text']]));
		$this->assertSame(['system' => 'tracker'], NoteSource::fromArray(['system' => ' tracker ', 'metadata' => 'no map'])?->toArray());
	}

	public function testTheLinksIdBecomesTheNotesSourceId(): void {
		$draft = (new NoteDraft(objectUuid: 'o', message: 'Hi'))->withSource(NoteSource::fromArray(['externalId' => 'c-9']));

		$this->assertSame('c-9', $draft->externalId());
	}
}
