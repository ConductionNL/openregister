<?php

/**
 * ObjectNamesByUuid: every asked uuid answered, from one cross-table read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ObjectNamesByUuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-11-audit-report-names-in-one-read/tasks.md
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ObjectNamesByUuid::class)]
#[UsesClass(ObjectEntity::class)]
final class ObjectNamesByUuidTest extends TestCase {

	public function testEveryUuidIsAnsweredFromOneReadWithoutDeletedObjects(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-a');
		$object->setName('A');
		$stray = new ObjectEntity();
		$stray->setUuid('not-asked');
		$stray->setName('X');

		$tables = $this->createMock(MagicCrossTableReaderInterface::class);
		$tables->expects($this->once())->method('findMultipleAcrossAllMagicTables')
			->with(['obj-a', 'gone'], false)
			->willReturn([$object, $stray]);

		$this->assertSame(['obj-a' => 'A', 'gone' => ''], (new ObjectNamesByUuid(tables: $tables))->namesByUuid(uuids: ['obj-a', 'gone']));
	}

	public function testNoUuidsReadNothing(): void {
		$tables = $this->createMock(MagicCrossTableReaderInterface::class);
		$tables->expects($this->never())->method('findMultipleAcrossAllMagicTables');

		$this->assertSame([], (new ObjectNamesByUuid(tables: $tables))->namesByUuid(uuids: []));
	}
}
