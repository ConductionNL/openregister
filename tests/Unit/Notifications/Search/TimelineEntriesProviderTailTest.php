<?php

/**
 * Tail tests for TimelineEntriesProvider: a hit whose entry carries no message.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Search\TimelineEntriesProvider;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCA\OpenRegister\Notifications\Service\Timeline\EntrySearch;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntrySearchService;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A message-less entry is listed with an empty subline.
 */
#[CoversClass(TimelineEntriesProvider::class)]
#[UsesClass(ObjectDeepLinks::class)]
#[UsesClass(EntrySearch::class)]
#[UsesClass(TimelineEntry::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TimelineEntriesProviderTailTest extends TestCase {

	/**
	 * An entry with a null message gets an empty excerpt and is still listed.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAMessageHasAnEmptySubline(): void {
		$entry = new TimelineEntry();
		$entry->setUuid('e-1');
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setName('Case');
		$object->setRegister('3');
		$object->setSchema('7');
		$search = $this->createMock(TimelineEntrySearchService::class);
		$search->method('findHits')->willReturn([['entry' => $entry, 'object' => $object]]);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/o');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$filter = $this->createMock(IFilter::class);
		$filter->method('get')->willReturn('boiler');
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(static fn (string $name): ?IFilter => ($name === 'term' ? $filter : null));

		$provider = new TimelineEntriesProvider($l10n, new OneServiceContainer(TimelineEntrySearchService::class, $search), new ObjectDeepLinks(urls: $urls));
		$row = $provider->search($this->createMock(IUser::class), $query)->jsonSerialize()['entries'][0]->jsonSerialize();

		$this->assertSame('', $row['subline']);
		$this->assertSame('/o#entry-e-1', $row['resourceUrl']);
	}//end testAnEntryWithoutAMessageHasAnEmptySubline()
}//end class
