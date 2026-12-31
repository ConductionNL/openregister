<?php

/**
 * Unit tests for TimelineEntrySearchService — entries searched across objects.
 *
 * Two things are asserted separately here because they live in different
 * places for different reasons: the VISIBILITY filter must reach the
 * STATEMENT, and the OBJECT ACCESS check must drop hits the searcher may not
 * read. A test that only counted results could pass with either one missing.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Db\TimelineSearch;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Notifications\Service\Timeline\EntrySearch;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntrySearchService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineHitObjects;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * TimelineEntrySearchServiceTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class TimelineEntrySearchServiceTest extends TestCase {
	/**
	 * Record mapper mock.
	 *
	 * @var TimelineEntryMapper&MockObject
	 */
	private TimelineEntryMapper&MockObject $entries;

	/**
	 * Object service mock.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Visibility service mock.
	 *
	 * @var TimelineVisibilityService&MockObject
	 */
	private TimelineVisibilityService&MockObject $visibility;

	/**
	 * Service under test.
	 *
	 * @var TimelineEntrySearchService
	 */
	private TimelineEntrySearchService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->entries = $this->createMock(TimelineEntryMapper::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->visibility = $this->createMock(TimelineVisibilityService::class);
		$this->visibility->method('normalise')->willReturnCallback(
			static function (?string $value): string {
				if ($value === 'public') {
					return 'public';
				}

				return 'internal';
			}
		);

		$this->service = new TimelineEntrySearchService(
			$this->entries,
			new TimelineHitObjects($this->objects, $this->createMock(LoggerInterface::class)),
			$this->visibility
		);
	}

	private function entry(string $uuid, string $objectUuid, string $visibility = 'internal'): TimelineEntry {
		$entry = new TimelineEntry();
		$entry->setUuid($uuid);
		$entry->setObjectUuid($objectUuid);
		$entry->setVisibility($visibility);
		$entry->setMessage('betreft de heer Jansen');

		return $entry;
	}

	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}

	/**
	 * Let every object resolve.
	 *
	 * @param array<int,string> $readable The uuids the searcher may read.
	 *
	 * @return void
	 */
	private function readable(array $readable): void {
		$this->objects->method('find')->willReturnCallback(
			function (mixed $id) use ($readable): ?ObjectEntity {
				if (in_array((string)$id, $readable, true) === false) {
					return null;
				}

				return $this->object((string)$id);
			}
		);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-timeline-entries-are-searched-across-objects-req-ter-006
	 */
	public function testAWooRequestFindsEveryMentionOfASubject(): void {
		$this->entries->method('searchEntries')->willReturn(
			[
				$this->entry('e1', 'case-1'),
				$this->entry('e2', 'case-2'),
				$this->entry('e3', 'case-3'),
			]
		);
		$this->readable(['case-1', 'case-2', 'case-3']);

		$hits = $this->service->findHits(new EntrySearch('Jansen'));

		$this->assertCount(3, $hits);
		$this->assertSame(
			['case-1', 'case-2', 'case-3'],
			array_map(static fn (array $hit): string => (string)$hit['object']->getUuid(), $hits)
		);
	}

	public function testAHitNamesBothTheObjectAndTheEntry(): void {
		$this->entries->method('searchEntries')->willReturn([$this->entry('e1', 'case-1')]);
		$this->readable(['case-1']);

		$rows = $this->service->findHitsAsArrays(new EntrySearch('Jansen'));

		$this->assertSame('e1', $rows[0]['id']);
		$this->assertSame('case-1', $rows[0]['object']['uuid']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-timeline-entries-are-searched-across-objects-req-ter-006
	 */
	public function testAnEntryOnAnUnreadableObjectIsAbsent(): void {
		$this->entries->method('searchEntries')->willReturn(
			[$this->entry('e1', 'case-1'), $this->entry('e2', 'forbidden')]
		);
		$this->readable(['case-1']);

		$hits = $this->service->findHits(new EntrySearch('Jansen'));

		$this->assertCount(1, $hits);
		$this->assertSame('e1', $hits[0]['entry']->getUuid());
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-timeline-entries-are-searched-across-objects-req-ter-006
	 */
	public function testAnInternalEntryStaysOutOfAPublicReadersResults(): void {
		// The assertion is on the ARGUMENT, not on the returned rows: the
		// filter has to reach the statement. A service that fetched everything
		// and then dropped the internal rows would return the same list here
		// and still ship the wrong count and a short page.
		$this->entries->expects($this->once())->method('searchEntries')
			->with(
				$this->callback(
					static fn (TimelineSearch $search): bool => $search->scope->objectUuids === null && $search->visibility === 'public'
				)
			)
			->willReturn([]);

		$this->service->findHits(new EntrySearch('Jansen', 'public'));
	}

	public function testAnUnfilteredSearchPassesNoVisibilityCondition(): void {
		$this->entries->expects($this->once())->method('searchEntries')
			->with($this->callback(static fn (TimelineSearch $search): bool => $search->scope->objectUuids === null && $search->visibility === null))
			->willReturn([]);

		$this->service->findHits(new EntrySearch('Jansen'));
	}

	public function testTheStatementOverFetchesSoTheAccessCheckCanDropRows(): void {
		$this->entries->expects($this->once())->method('searchEntries')
			->with(
				$this->callback(static fn (TimelineSearch $search): bool => $search->scope->limit === (10 * TimelineEntrySearchService::OVERFETCH))
			)
			->willReturn([]);

		$this->service->findHits(new EntrySearch('Jansen', null, null, 10));
	}

	public function testAnObjectIsResolvedOncePerRequestHoweverManyEntriesMatched(): void {
		$this->entries->method('searchEntries')->willReturn(
			[
				$this->entry('e1', 'case-1'),
				$this->entry('e2', 'case-1'),
				$this->entry('e3', 'case-1'),
			]
		);
		$this->objects->expects($this->once())->method('find')->willReturn($this->object('case-1'));

		$this->assertCount(3, $this->service->findHits(new EntrySearch('Jansen')));
	}

	public function testARefusalIsRememberedAsFirmlyAsAnAdmission(): void {
		$this->entries->method('searchEntries')->willReturn(
			[$this->entry('e1', 'forbidden'), $this->entry('e2', 'forbidden')]
		);
		// One refused read, not two: without memoing the refusal, a search
		// matching forty entries on one forbidden case runs forty refused reads.
		$this->objects->expects($this->once())->method('find')->willReturn(null);

		$this->assertSame([], $this->service->findHits(new EntrySearch('Jansen')));
	}

	public function testThePageStopsAtTheLimitEvenWhenMoreResolved(): void {
		$this->entries->method('searchEntries')->willReturn(
			[
				$this->entry('e1', 'case-1'),
				$this->entry('e2', 'case-2'),
				$this->entry('e3', 'case-3'),
			]
		);
		$this->readable(['case-1', 'case-2', 'case-3']);

		$this->assertCount(2, $this->service->findHits(new EntrySearch('Jansen', null, null, 2)));
	}

	public function testAnEmptyTermSearchesNothing(): void {
		$this->entries->expects($this->never())->method('searchEntries');

		$this->assertSame([], $this->service->findHits(new EntrySearch('   ')));
	}

	public function testAReadThatThrowsIsARefusalRatherThanAFailedSearch(): void {
		$this->entries->method('searchEntries')->willReturn([$this->entry('e1', 'case-1')]);
		$this->objects->method('find')->willThrowException(new \RuntimeException('forbidden'));

		$this->assertSame([], $this->service->findHits(new EntrySearch('Jansen')));
	}

	public function testARefusalByAThrowingReadIsRememberedToo(): void {
		$this->entries->method('searchEntries')->willReturn(
			[$this->entry('e1', 'forbidden'), $this->entry('e2', 'forbidden'), $this->entry('e3', 'case-1')]
		);
		$this->objects->expects($this->exactly(2))->method('find')->willReturnCallback(
			fn (string $id): object => $id === 'case-1' ? $this->object('case-1') : throw new \RuntimeException('forbidden')
		);

		$this->assertCount(1, $this->service->findHits(new EntrySearch('Jansen')));
	}
}
