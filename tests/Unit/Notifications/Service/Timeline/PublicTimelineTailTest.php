<?php

/**
 * Tail tests for PublicTimeline: an entry whose moment cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimeline;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An unreadable moment sorts last.
 */
#[CoversClass(PublicTimeline::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectNotesQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PublicTimelineTailTest extends TestCase {

	/**
	 * A note with an unreadable date comes after one with a readable date.
	 *
	 * @return void
	 */
	public function testAnUnreadableMomentSortsLast(): void {
		$entries = $this->createMock(TimelineEntryService::class);
		$entries->method('listForObject')->willReturn([]);
		$notes = $this->createMock(NoteService::class);
		$notes->method('listNotes')->willReturn(
			[
				['id' => 1, 'message' => 'undated', 'createdAt' => 'not a date'],
				['id' => 2, 'message' => 'dated', 'createdAt' => '2026-05-04T09:12:00+02:00'],
			]
		);
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');

		$timeline = new PublicTimeline(entries: $entries, notes: $notes, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(['dated', 'undated'], array_column($timeline->forObject(object: $object), 'message'));
	}//end testAnUnreadableMomentSortsLast()
}//end class
