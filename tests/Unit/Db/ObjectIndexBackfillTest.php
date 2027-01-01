<?php

/**
 * The object index backfill: resumable, and complete only when every table copied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectIndexBackfill;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ObjectIndexBackfillTest extends TestCase {

	private MagicMapper&MockObject $magicMapper;

	private ObjectIndexMapper&MockObject $index;

	/**
	 * Tables syncTable() was called for.
	 *
	 * @var string[]
	 */
	private array $synced = [];

	protected function setUp(): void {
		parent::setUp();
		$this->synced = [];
		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->magicMapper->method('getExistingRegisterSchemaTables')->willReturn([
			['registerId' => 2, 'schemaId' => 1, 'tableName' => 'oc_openregister_table_2_1'],
			['registerId' => 1, 'schemaId' => 5, 'tableName' => 'oc_openregister_table_1_5'],
			['registerId' => 1, 'schemaId' => 3, 'tableName' => 'oc_openregister_table_1_3'],
		]);
		$this->index = $this->createMock(ObjectIndexMapper::class);
	}//end setUp()

	/**
	 * The backfill under test.
	 *
	 * @return ObjectIndexBackfill
	 */
	private function backfill(): ObjectIndexBackfill {
		return new ObjectIndexBackfill(magicMapper: $this->magicMapper, index: $this->index, logger: $this->createMock(LoggerInterface::class));
	}//end backfill()

	public function testEveryTableIsCopiedInNameOrderAndTheIndexMarkedComplete(): void {
		$this->index->method('cursor')->willReturn('');
		$this->index->method('syncTable')->willReturnCallback(function (string $tableName): int {
			$this->synced[] = $tableName;
			return 2;
		});
		$this->index->expects($this->once())->method('pruneTablesExcept')
			->with(['openregister_table_1_3', 'openregister_table_1_5', 'openregister_table_2_1']);
		$this->index->expects($this->once())->method('markComplete');

		$report = $this->backfill()->run();

		$this->assertSame(['openregister_table_1_3', 'openregister_table_1_5', 'openregister_table_2_1'], $this->synced);
		$this->assertSame(['tables' => 3, 'rows' => 6, 'failed' => [], 'complete' => true], $report);
	}//end testEveryTableIsCopiedInNameOrderAndTheIndexMarkedComplete()

	public function testARunContinuesAfterTheCursor(): void {
		$this->index->method('cursor')->willReturn('openregister_table_1_5');
		$this->index->method('syncTable')->willReturnCallback(function (string $tableName): int {
			$this->synced[] = $tableName;
			return 0;
		});

		$this->backfill()->run();

		$this->assertSame(['openregister_table_2_1'], $this->synced);
	}//end testARunContinuesAfterTheCursor()

	public function testAFailedTableLeavesTheIndexIncomplete(): void {
		$this->index->method('cursor')->willReturn('');
		$this->index->method('syncTable')->willReturnCallback(function (string $tableName): int {
			if ($tableName === 'openregister_table_1_5') {
				throw new RuntimeException('broken table');
			}

			return 1;
		});
		$this->index->expects($this->never())->method('markComplete');
		$this->index->expects($this->once())->method('setCursor')->with('openregister_table_1_3');

		$report = $this->backfill()->run();

		$this->assertFalse($report['complete']);
		$this->assertSame(['openregister_table_1_5'], $report['failed']);
		$this->assertSame(2, $report['tables']);
	}//end testAFailedTableLeavesTheIndexIncomplete()

	public function testAnExhaustedBudgetStopsWithoutMarkingComplete(): void {
		$this->index->method('cursor')->willReturn('');
		$this->index->expects($this->never())->method('syncTable');
		$this->index->expects($this->never())->method('markComplete');

		$report = $this->backfill()->run(budgetSeconds: 0.0);

		$this->assertFalse($report['complete']);
	}//end testAnExhaustedBudgetStopsWithoutMarkingComplete()

	public function testRestartIgnoresTheCursor(): void {
		$this->index->method('cursor')->willReturn('openregister_table_2_1');
		$this->index->method('syncTable')->willReturnCallback(function (string $tableName): int {
			$this->synced[] = $tableName;
			return 0;
		});

		$this->backfill()->run(restart: true);

		$this->assertCount(3, $this->synced);
	}//end testRestartIgnoresTheCursor()

	public function testProgressHearsEachTableWithItsRowCount(): void {
		$this->index->method('cursor')->willReturn('');
		$this->index->method('syncTable')->willReturnCallback(
			static fn (string $tableName): int => ($tableName === 'openregister_table_1_5' ? 4 : 1)
		);

		$heard = [];
		$this->backfill()->run(progress: static function (string $tableName, int $rows) use (&$heard): void {
			$heard[] = [$tableName, $rows];
		});

		$this->assertSame(
			[['openregister_table_1_3', 1], ['openregister_table_1_5', 4], ['openregister_table_2_1', 1]],
			$heard
		);
	}//end testProgressHearsEachTableWithItsRowCount()

	public function testTheBackfillIsCompleteExactlyWhenTheIndexIsReadable(): void {
		$this->index->method('isReadable')->willReturnOnConsecutiveCalls(false, true);

		$this->assertFalse($this->backfill()->isComplete());
		$this->assertTrue($this->backfill()->isComplete());
	}//end testTheBackfillIsCompleteExactlyWhenTheIndexIsReadable()
}//end class
