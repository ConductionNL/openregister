<?php

/**
 * RecordImportServiceTailTest: a search that answers a count instead of objects matches nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFile;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportRequest;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportTarget;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportService;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * RecordImportService when the identifier search answers an integer.
 */
#[CoversClass(RecordImportService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ConfirmedMapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordImportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordImportTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BatchOperationStatus::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\StreamingSave::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RecordImportServiceTailTest extends TestCase {

	/**
	 * A count answer is no match, so the row is created rather than updated.
	 *
	 * @return void
	 */
	public function testACountAnswerMatchesNothingAndTheRowIsCreated(): void {
		$path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
		file_put_contents($path, "ref,Plaats\nA-1,Utrecht\n");

		$saved   = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjects')->willReturn(5);
		$objects->expects($this->once())->method('saveObjectsStreaming')->willReturnCallback(
			static function (StreamingSave $save) use (&$saved): BatchOperationStatus {
				$status = new BatchOperationStatus();
				foreach ($save->rows as $row) {
					$saved[] = $row;
					$status->recordCreated('new-1');
				}

				return $status;
			}
		);

		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(9);
		$mapping = (new ColumnMapper())->confirm(['ref', 'Plaats'], ['reference', 'city'], ['ref' => 'reference', 'Plaats' => 'city'], 'reference');

		try {
			$result = (new RecordImportService($objects))->import(
				new RecordImportRequest(new RecordFile($path, RecordFileReader::CSV), new RecordImportTarget($register, $schema), $mapping)
			);
		} finally {
			@unlink($path);
		}

		$this->assertSame([['reference' => 'A-1', 'city' => 'Utrecht']], $saved);
		$this->assertSame(1, $result['createdCount']);
		$this->assertSame(0, $result['updatedCount']);
	}//end testACountAnswerMatchesNothingAndTheRowIsCreated()

	/**
	 * A hit that carries no uuid is not a match, so one real hit beside it updates that object instead of refusing the row as ambiguous.
	 *
	 * @return void
	 */
	public function testAHitWithoutAUuidIsNoMatch(): void {
		$path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
		file_put_contents($path, "ref,Plaats\nA-1,Utrecht\n");

		$saved   = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjects')->willReturn(['stray', ['@self' => []], ['@self' => ['id' => 'u-1']]]);
		$objects->expects($this->once())->method('saveObjectsStreaming')->willReturnCallback(
			static function (StreamingSave $save) use (&$saved): BatchOperationStatus {
				$status = new BatchOperationStatus();
				foreach ($save->rows as $row) {
					$saved[] = $row;
					$status->recordUpdated('u-1');
				}

				return $status;
			}
		);

		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(9);
		$mapping = (new ColumnMapper())->confirm(['ref', 'Plaats'], ['reference', 'city'], ['ref' => 'reference', 'Plaats' => 'city'], 'reference');

		try {
			$result = (new RecordImportService($objects))->import(
				new RecordImportRequest(new RecordFile($path, RecordFileReader::CSV), new RecordImportTarget($register, $schema), $mapping)
			);
		} finally {
			@unlink($path);
		}

		$this->assertSame([['reference' => 'A-1', 'city' => 'Utrecht', 'id' => 'u-1']], $saved);
		$this->assertSame(0, $result['createdCount']);
	}//end testAHitWithoutAUuidIsNoMatch()
}//end class
