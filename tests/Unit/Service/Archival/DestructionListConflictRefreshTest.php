<?php

/**
 * Destruction-list entries refreshed with their current link conflicts: every
 * entry keeps its other keys and gets its own conflicts, the truncation flag
 * and the moment of the check, and the count adds up every conflict.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * DestructionListConflictRefresh::refresh.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DestructionListConflictRefreshTest extends TestCase {

	private const CHECKED_AT = '2026-12-29T14:00:00+00:00';

	private function clock(): ITimeFactory {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable(self::CHECKED_AT));
		return $clock;
	}//end clock()

	public function testEveryEntryGetsItsOwnConflictsAndTheCountAddsThemUp(): void {
		$first = new ObjectEntity();
		$first->setUuid('e-1');
		$second = new ObjectEntity();
		$second->setUuid('e-2');
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->with(['e-1', 'e-2'])->willReturn([$first, $second]);
		$one       = ['conflicts' => [['uuid' => 'a']], 'truncated' => false];
		$two       = ['conflicts' => [['uuid' => 'b'], ['uuid' => 'c']], 'truncated' => true];
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->method('forEntries')->willReturn(['e-1' => $one, 'e-2' => $two]);

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class), $this->clock());
		$result  = $refresh->refresh([['uuid' => 'e-1', 'title' => 'First'], ['uuid' => 'e-2'], ['uuid' => 'e-1']]);

		$this->assertSame(self::CHECKED_AT, $result['checkedAt']);
		$this->assertSame(4, $result['count']);
		$this->assertSame(
			[
				'uuid'                   => 'e-1',
				'title'                  => 'First',
				'linkConflicts'          => [['uuid' => 'a']],
				'linkConflictsTruncated' => false,
				'linkConflictsCheckedAt' => self::CHECKED_AT,
			],
			$result['entries'][0]
		);
		$this->assertSame($two['conflicts'], $result['entries'][1]['linkConflicts']);
		$this->assertTrue($result['entries'][1]['linkConflictsTruncated']);
		$this->assertSame($one['conflicts'], $result['entries'][2]['linkConflicts']);
	}//end testEveryEntryGetsItsOwnConflictsAndTheCountAddsThemUp()

	public function testAnEntryWithoutAUuidIsPartialAndCountsNothing(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->never())->method('forEntries');

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class), $this->clock());
		$result  = $refresh->refresh([['title' => 'No uuid']]);

		$this->assertSame(0, $result['count']);
		$this->assertSame(
			['title' => 'No uuid', 'linkConflicts' => [], 'linkConflictsTruncated' => true, 'linkConflictsCheckedAt' => self::CHECKED_AT],
			$result['entries'][0]
		);
	}//end testAnEntryWithoutAUuidIsPartialAndCountsNothing()

	public function testNoEntriesGiveAnEmptyRefreshWithTheCheckMoment(): void {
		$refresh = new DestructionListConflictRefresh(
			$this->createMock(DestructionListLinkConflicts::class),
			$this->createMock(ObjectReaderInterface::class),
			$this->createMock(LoggerInterface::class),
			$this->clock()
		);

		$this->assertSame(['entries' => [], 'checkedAt' => self::CHECKED_AT, 'count' => 0], $refresh->refresh([]));
	}//end testNoEntriesGiveAnEmptyRefreshWithTheCheckMoment()
}//end class
