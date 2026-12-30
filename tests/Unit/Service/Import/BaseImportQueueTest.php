<?php

/**
 * BaseImportQueue stages an uploaded base export and queues one bulk job for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportQueue;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseImportQueue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPlanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportRunServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportUpload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaserowBaseReader::class)]
final class BaseImportQueueTest extends TestCase {

	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	/** @var InMemoryRunRecords The job records the queue opens. */
	private InMemoryRunRecords $records;

	/** @var list<array{0: string, 1: array<string, mixed>}> */
	private array $queued = [];

	/** @var string The uploaded export, a copy of the fixture. */
	private string $upload = '';

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
		$this->upload  = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $this->upload);
	}

	protected function tearDown(): void {
		@unlink($this->upload);
	}

	private function queue(): BaseImportQueue {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, array $argument): void {
				$this->queued[] = [$job, $argument];
			}
		);

		return new BaseImportQueue(
			services: new BaseImportRunServices(
				records: $this->records,
				jobList: $jobList,
				planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
				writers: new BaseImportWriters(
					transfer: $this->createMock(ConfigurationTransferInterface::class),
					configurations: $this->createMock(ConfigurationMapperInterface::class),
					previews: $this->createMock(ImportPreviewServiceInterface::class),
					rows: $this->createMock(ImportPreviewRowMapperInterface::class)
				)
			)
		);
	}

	public function testTheJobIsOpenedRunningWithItsParametersAndQueuedOnce(): void {
		$job = $this->queue()->queue(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $this->upload),
			options: new BaseImportOptions(overrides: ['register' => ['slug' => 'werk']], policy: null, trial: false, views: true)
		);
		@unlink($job['selection']['path']);

		self::assertSame(BaseImportRun::ACTION, $job['action']);
		self::assertSame(RunRecordsInterface::STATE_RUNNING, $job['state']);
		self::assertSame(RunRecordsInterface::SELECTION_FILE_ROWS, $job['selectionType']);
		self::assertSame('beheer', $job['startedBy']);
		self::assertSame('baserow', $job['parameters']['format']);
		self::assertSame('upsert', $job['parameters']['policy']);
		self::assertSame(['register' => ['slug' => 'werk']], $job['parameters']['overrides']);
		self::assertFalse($job['parameters']['trial']);
		self::assertTrue($job['parameters']['views']);
		self::assertSame(array_sum($job['selection']['tables']), $job['total']);
		self::assertSame(
			[
				[
					ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
					['phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_BASE, 'job_id' => $job['id']],
				],
			],
			$this->queued
		);
	}

	public function testTheUploadIsStagedAsACopyUnderTheImportPrefix(): void {
		$job    = $this->queue()->queue(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $this->upload),
			options: new BaseImportOptions()
		);
		$staged = $job['selection']['path'];

		self::assertStringStartsWith(BaseImportRun::FILE_PREFIX, basename($staged));
		self::assertFileEquals(self::FIXTURE, $staged);
		self::assertFileExists($this->upload);
		@unlink($staged);
	}

	public function testATrialCapsEveryTableAtTheTrialRows(): void {
		$job = $this->queue()->queue(
			upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $this->upload),
			options: new BaseImportOptions(trial: true)
		);
		@unlink($job['selection']['path']);

		self::assertTrue($job['parameters']['trial']);
		foreach ($job['selection']['tables'] as $rows) {
			self::assertLessThanOrEqual(BaseImportRun::TRIAL_ROWS, $rows);
		}
	}

	public function testAnUploadThatCannotBeCopiedIsRefusedBeforeAJobOpens(): void {
		$queue = $this->queue();
		unlink($this->upload);

		try {
			$queue->queue(upload: new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $this->upload), options: new BaseImportOptions());
			self::fail('A missing upload must be refused.');
		} catch (InvalidArgumentException $e) {
			self::assertSame([], $this->queued);
		}
	}
}//end class
