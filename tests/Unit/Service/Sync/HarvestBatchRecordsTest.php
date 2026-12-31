<?php

/**
 * HarvestBatchRecords: the sync records of a batch harvest and its error list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncFailure;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Service\Sync\HarvestBatch;
use OCA\OpenRegister\Service\Sync\HarvestBatchRecords;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SyncRecordStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestBatchRecords::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestRun::class)]
final class HarvestBatchRecordsTest extends TestCase {

	/**
	 * A gathered item becomes a FETCHED record carrying its raw data and one attempt.
	 *
	 * @return void
	 */
	public function testEachItemBecomesAFetchedRecord(): void {
		$mapper      = $this->createMock(SyncRecordMapperInterface::class);
		$transitions = [];
		$mapper->method('createPending')->willReturnCallback(
			function ($execution, string $externalId): SyncRecord {
				$record = new SyncRecord();
				$record->setExternalId($externalId);
				return $record;
			}
		);
		$mapper->method('transitionStatus')->willReturnCallback(
			function (SyncRecord $record, string $status) use (&$transitions): SyncRecord {
				$transitions[] = [$record->getExternalId(), $status];
				return $record;
			}
		);
		$records = new HarvestBatchRecords($mapper, $this->createMock(LoggerInterface::class));

		$fetched = $records->fetched($this->harvestRun(), new HarvestBatch(items: ['a' => ['x' => 1], 7 => ['x' => 2]], complete: true));

		$this->assertCount(2, $fetched);
		$this->assertSame(['x' => 1], $fetched[0]->getRawData());
		$this->assertSame(1, $fetched[1]->getAttempts());
		$this->assertSame([['a', SyncRecordStatus::FETCHED], ['7', SyncRecordStatus::FETCHED]], $transitions);
	}//end testEachItemBecomesAFetchedRecord()

	/**
	 * A reported item error is a FETCH_ERROR record that keeps the previous record's data, and is logged.
	 *
	 * @return void
	 */
	public function testAReportedErrorKeepsThePreviousDataAndIsLogged(): void {
		$previous = new SyncRecord();
		$previous->setRawData(['old' => true]);
		$previous->setContentHash('h1');
		$previous->setObjectUuid('obj-1');
		$previous->setLastAppliedAt(new DateTime('2026-01-01'));

		$mapper = $this->createMock(SyncRecordMapperInterface::class);
		$mapper->method('findByExternalId')->willReturnCallback(fn (int $sourceId, string $id): ?SyncRecord => ($id === 'b' ? $previous : null));
		$mapper->method('createPending')->willReturnCallback(fn () => new SyncRecord());
		$failures = [];
		$mapper->method('recordFailure')->willReturnCallback(
			function (SyncRecord $record, SyncFailure $failure) use (&$failures): SyncRecord {
				$failures[] = [$record, $failure];
				return $record;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');
		$records = new HarvestBatchRecords($mapper, $logger);

		$records->recordErrors($this->harvestRun(), new HarvestBatch(items: [], complete: true, errors: [['externalId' => 'b', 'message' => 'gone'], ['externalId' => 'c', 'message' => 'bad'], ['message' => 'no id']]));

		$this->assertCount(2, $failures);
		[$kept, $failure] = $failures[0];
		$this->assertSame(SyncRecordStatus::FETCH_ERROR, $failure->status);
		$this->assertSame('gone', $failure->message);
		$this->assertSame(['old' => true], $kept->getRawData());
		$this->assertSame('h1', $kept->getContentHash());
		$this->assertSame('obj-1', $kept->getObjectUuid());
		$this->assertSame(1, $kept->getAttempts());
		$this->assertNull($failures[1][0]->getObjectUuid());
	}//end testAReportedErrorKeepsThePreviousDataAndIsLogged()

	/**
	 * The error list keeps at most MAX_SUMMARY_ERRORS entries, ids as strings or null, messages as strings.
	 *
	 * @return void
	 */
	public function testTheErrorListIsCappedAndNormalised(): void {
		$errors = [['externalId' => 5, 'message' => 'x'], ['message' => null]];
		for ($i = 0; $i < HarvestPipelineService::MAX_SUMMARY_ERRORS; $i++) {
			$errors[] = ['externalId' => 'e' . $i, 'message' => 'm'];
		}

		$list = (new HarvestBatchRecords($this->createMock(SyncRecordMapperInterface::class), $this->createMock(LoggerInterface::class)))
			->errorList(new HarvestBatch(items: [], complete: false, errors: $errors));

		$this->assertCount(HarvestPipelineService::MAX_SUMMARY_ERRORS, $list);
		$this->assertSame(['externalId' => '5', 'message' => 'x'], $list[0]);
		$this->assertSame(['externalId' => null, 'message' => ''], $list[1]);
	}//end testTheErrorListIsCappedAndNormalised()

	/**
	 * A harvest run of one source.
	 *
	 * @return HarvestRun
	 */
	private function harvestRun(): HarvestRun {
		$source = new Source();
		$source->setId(3);
		$source->setUuid('src-1');

		return new HarvestRun($source, $this->createMock(SourceFetcherInterface::class), 'exec-1');
	}//end harvestRun()
}//end class
