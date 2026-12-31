<?php

declare(strict_types=1);

/**
 * The conflicts of destruction-list entries are recomputed when a reviewer reads them.
 *
 * A record that cannot be read, or a read that fails as a whole, must never come
 * back as "no conflicts": it comes back as an empty list flagged truncated. These
 * tests pin that, the per-entry check time and the total count.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(DestructionListConflictRefresh::class)]
final class DestructionListConflictRefreshCoverageTest extends TestCase {

	private const CONFLICT = ['uuid' => 'linked-1', 'reason' => 'kept longer'];

	private function clock(): ITimeFactory {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-12-28T10:00:00+00:00'));
		return $clock;
	}

	/**
	 * A refresh over a reader and a conflict finder that answer as given.
	 *
	 * @param array<int, string>   $readable  The uuids the reader returns a record for.
	 * @param array<string, mixed> $conflicts What the conflict finder answers, by uuid.
	 * @param array<int, mixed>    $asked     Filled with the uuids the reader was asked for.
	 */
	private function refresh(array $readable, array $conflicts, ?array &$asked = null, ?LoggerInterface $logger = null): DestructionListConflictRefresh {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturnCallback(
			function (array $ids) use ($readable, &$asked): array {
				$asked = $ids;
				$records = [];
				foreach (array_intersect($ids, $readable) as $uuid) {
					$records[$uuid] = $this->createMock(ObjectEntity::class);
				}

				return $records;
			}
		);
		$linkConflicts = $this->createMock(DestructionListLinkConflicts::class);
		$linkConflicts->method('forEntries')->willReturnCallback(
			static function (array $entries) use ($conflicts): array {
				// Only the records the reader returned reach the finder.
				return array_slice($conflicts, 0, count($entries), true);
			}
		);

		return new DestructionListConflictRefresh($linkConflicts, $objects, $logger ?? new NullLogger(), $this->clock());
	}

	public function testEveryEntryGetsItsCurrentConflictsAndTheMomentOfTheCheck(): void {
		$refresh = $this->refresh(
			readable: ['a', 'b'],
			conflicts: [
				'a' => ['conflicts' => [self::CONFLICT, self::CONFLICT], 'truncated' => false],
				'b' => ['conflicts' => [], 'truncated' => false],
			]
		);

		$result = $refresh->refresh(entries: [['uuid' => 'a', 'title' => 'Case A'], ['uuid' => 'b']]);

		$this->assertSame('2026-12-28T10:00:00+00:00', $result['checkedAt']);
		$this->assertSame(2, $result['count']);
		$this->assertSame('Case A', $result['entries'][0]['title']);
		$this->assertSame([self::CONFLICT, self::CONFLICT], $result['entries'][0]['linkConflicts']);
		$this->assertFalse($result['entries'][0]['linkConflictsTruncated']);
		$this->assertSame([], $result['entries'][1]['linkConflicts']);
		$this->assertFalse($result['entries'][1]['linkConflictsTruncated']);
		$this->assertSame('2026-12-28T10:00:00+00:00', $result['entries'][1]['linkConflictsCheckedAt']);
	}

	public function testAnEntryWhoseRecordCannotBeReadIsPartialNeverClean(): void {
		$refresh = $this->refresh(
			readable: ['a'],
			conflicts: ['a' => ['conflicts' => [self::CONFLICT], 'truncated' => false]]
		);

		$result = $refresh->refresh(entries: [['uuid' => 'a'], ['uuid' => 'gone']]);

		$this->assertSame([], $result['entries'][1]['linkConflicts']);
		$this->assertTrue($result['entries'][1]['linkConflictsTruncated']);
		$this->assertSame(1, $result['count']);
	}

	public function testAReadThatFailsMarksEveryEntryPartialAndIsLogged(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new RuntimeException('database down'));
		$linkConflicts = $this->createMock(DestructionListLinkConflicts::class);
		$linkConflicts->expects($this->never())->method('forEntries');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('database down'));

		$result = (new DestructionListConflictRefresh($linkConflicts, $objects, $logger, $this->clock()))
			->refresh(entries: [['uuid' => 'a'], ['uuid' => 'b']]);

		$this->assertSame(0, $result['count']);
		foreach ($result['entries'] as $entry) {
			$this->assertSame([], $entry['linkConflicts']);
			$this->assertTrue($entry['linkConflictsTruncated']);
		}
	}

	public function testEachRecordIsReadOnceAndEntriesWithoutAUuidAreNotLookedUp(): void {
		$asked   = null;
		$refresh = $this->refresh(readable: ['a'], conflicts: ['a' => ['conflicts' => [], 'truncated' => false]], asked: $asked);

		$result = $refresh->refresh(entries: [['uuid' => 'a'], ['uuid' => 'a'], ['title' => 'no uuid']]);

		$this->assertSame(['a'], $asked);
		$this->assertCount(3, $result['entries']);
		$this->assertTrue($result['entries'][2]['linkConflictsTruncated']);
	}

	public function testAListWithoutEntriesReadsNothing(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');

		$result = (new DestructionListConflictRefresh($this->createMock(DestructionListLinkConflicts::class), $objects, new NullLogger(), $this->clock()))
			->refresh(entries: []);

		$this->assertSame(['entries' => [], 'checkedAt' => '2026-12-28T10:00:00+00:00', 'count' => 0], $result);
	}

	public function testOneEntryIsCheckedOnItsOwnBeforeADestroyAnswer(): void {
		$refresh = $this->refresh(readable: ['a'], conflicts: ['a' => ['conflicts' => [self::CONFLICT], 'truncated' => false]]);

		$this->assertSame(['conflicts' => [self::CONFLICT], 'truncated' => false], $refresh->forEntry(entryUuid: 'a'));
		$this->assertSame(['conflicts' => [], 'truncated' => true], $refresh->forEntry(entryUuid: 'gone'));
		$this->assertSame(['conflicts' => [], 'truncated' => true], $refresh->forEntry(entryUuid: ''));
	}

	public function testWithoutAClockTheSystemTimeIsUsed(): void {
		$before = new DateTimeImmutable('-1 second');
		$result = (new DestructionListConflictRefresh(
			$this->createMock(DestructionListLinkConflicts::class),
			$this->createMock(ObjectReaderInterface::class),
			new NullLogger()
		))->refresh(entries: []);

		$this->assertGreaterThanOrEqual($before, new DateTimeImmutable($result['checkedAt']));
	}
}
