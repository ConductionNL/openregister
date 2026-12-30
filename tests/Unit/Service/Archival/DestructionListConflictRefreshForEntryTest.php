<?php

/**
 * The link conflicts of one destruction-list entry read fresh: its own
 * conflicts when its record is found, a partial answer when it is not, when
 * no uuid is given, or when the records cannot be read.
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * DestructionListConflictRefresh::forEntry.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DestructionListConflictRefreshForEntryTest extends TestCase {

	private const PARTIAL = ['conflicts' => [], 'truncated' => true];

	public function testAFoundEntryGetsItsOwnConflicts(): void {
		$record = new ObjectEntity();
		$record->setUuid('e-1');
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->once())->method('findMultiple')->with(['e-1'])->willReturn(['k' => $record]);
		$found     = ['conflicts' => [['uuid' => 'other', 'reason' => 'linked']], 'truncated' => false];
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->once())->method('forEntries')->with([$record])->willReturn(['e-1' => $found, 'e-2' => self::PARTIAL]);

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame($found, $refresh->forEntry('e-1'));
	}//end testAFoundEntryGetsItsOwnConflicts()

	public function testAnEntryTheConflictsDoNotNameIsPartial(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn([]);
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->method('forEntries')->willReturn([]);

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(self::PARTIAL, $refresh->forEntry('gone'));
	}//end testAnEntryTheConflictsDoNotNameIsPartial()

	public function testABlankUuidIsPartialWithoutReadingAnything(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->expects($this->never())->method('findMultiple');
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->never())->method('forEntries');

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(self::PARTIAL, $refresh->forEntry(''));
	}//end testABlankUuidIsPartialWithoutReadingAnything()

	public function testUnreadableRecordsArePartialAndLogged(): void {
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willThrowException(new RuntimeException('table gone'));
		$conflicts = $this->createMock(DestructionListLinkConflicts::class);
		$conflicts->expects($this->never())->method('forEntries');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringEndsWith('reported partial: table gone'));

		$refresh = new DestructionListConflictRefresh($conflicts, $objects, $logger);

		$this->assertSame(self::PARTIAL, $refresh->forEntry('e-1'));
	}//end testUnreadableRecordsArePartialAndLogged()
}//end class
