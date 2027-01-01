<?php

/**
 * Tail tests for TimelineEntrySearchService: a hit that names no object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Db\TimelineEntryScope;
use OCA\OpenRegister\Notifications\Db\TimelineSearch;
use OCA\OpenRegister\Notifications\Service\Timeline\EntrySearch;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntrySearchService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineHitObjects;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An entry without an object uuid is never a hit and never asks for an object.
 */
#[CoversClass(TimelineEntrySearchService::class)]
#[UsesClass(EntrySearch::class)]
#[UsesClass(TimelineHitObjects::class)]
#[UsesClass(TimelineEntry::class)]
#[UsesClass(TimelineSearch::class)]
#[UsesClass(TimelineEntryScope::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class TimelineEntrySearchServiceTailTest extends TestCase {

	/**
	 * An entry whose object uuid is empty is dropped without a read.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAnObjectIsNoHit(): void {
		$orphan = new TimelineEntry();
		$orphan->setUuid('e-1');
		$orphan->setObjectUuid('');
		$entries = $this->createMock(TimelineEntryMapper::class);
		$entries->method('searchEntries')->willReturn([$orphan]);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');
		$service = new TimelineEntrySearchService(
			$entries,
			new TimelineHitObjects($objects, $this->createMock(LoggerInterface::class)),
			$this->createMock(TimelineVisibilityService::class)
		);

		$this->assertSame([], $service->findHits(new EntrySearch('Jansen')));
	}//end testAnEntryWithoutAnObjectIsNoHit()
}//end class
