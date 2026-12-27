<?php

/**
 * BaseImportQueueingTest: a base import job is opened and put on the background runner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportQueueing;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseImportQueueing::class)]
#[UsesClass(BaseImportOptions::class)]
#[UsesClass(BaseImportUpload::class)]
final class BaseImportQueueingTest extends TestCase {
	public function testATrialCountsAtMostTheTrialRowsPerTableAndQueuesTheJob(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, '{}');
		$opened = [];
		$records = $this->createMock(RunRecordsInterface::class);
		$records->method('open')->willReturnCallback(
			static function (array $fields) use (&$opened): array {
				$opened = $fields;
				return $fields + ['id' => 7];
			}
		);
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			['phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_BASE, 'job_id' => 7]
		);

		$job = (new BaseImportQueueing(records: $records, jobList: $jobs))->open(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload),
			request: ['plan' => ['format' => 'baserow', 'tables' => ['a' => 5, 'b' => 1000]], 'options' => new BaseImportOptions(overrides: [], policy: null, trial: true, views: true)]
		);
		@unlink($opened['selection']['path']);
		unlink($upload);

		$this->assertSame(7, $job['id']);
		$this->assertSame(['a' => 5, 'b' => BaseImportRun::TRIAL_ROWS], $opened['selection']['tables']);
		$this->assertSame(5 + BaseImportRun::TRIAL_ROWS, $opened['total']);
		$this->assertSame(BaseImportRun::ACTION, $opened['action']);
		$this->assertSame('beheer', $opened['startedBy']);
		$this->assertSame(RunRecordsInterface::STATE_RUNNING, $opened['state']);
		$this->assertTrue($opened['parameters']['trial']);
		$this->assertTrue($opened['parameters']['views']);
		$this->assertStringStartsWith(BaseImportRun::FILE_PREFIX, basename($opened['selection']['path']));
	}//end testATrialCountsAtMostTheTrialRowsPerTableAndQueuesTheJob()

	public function testAFullImportCountsEveryRow(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		$opened = [];
		$records = $this->createMock(RunRecordsInterface::class);
		$records->method('open')->willReturnCallback(
			static function (array $fields) use (&$opened): array {
				$opened = $fields;
				return $fields + ['id' => 1];
			}
		);

		(new BaseImportQueueing(records: $records, jobList: $this->createMock(IJobList::class)))->open(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload),
			request: ['plan' => ['format' => 'baserow', 'tables' => ['a' => 500]], 'options' => new BaseImportOptions()]
		);
		@unlink($opened['selection']['path']);
		unlink($upload);

		$this->assertSame(500, $opened['total']);
		$this->assertFalse($opened['parameters']['trial']);
	}//end testAFullImportCountsEveryRow()

	public function testAnUploadThatCannotBeStagedIsRefusedAndNothingIsQueued(): void {
		$records = $this->createMock(RunRecordsInterface::class);
		$records->expects($this->never())->method('open');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		$this->expectException(InvalidArgumentException::class);
		(new BaseImportQueueing(records: $records, jobList: $jobs))->open(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: '/nonexistent/upload.json'),
			request: ['plan' => ['format' => 'baserow', 'tables' => []], 'options' => new BaseImportOptions()]
		);
	}//end testAnUploadThatCannotBeStagedIsRefusedAndNothingIsQueued()
}//end class
