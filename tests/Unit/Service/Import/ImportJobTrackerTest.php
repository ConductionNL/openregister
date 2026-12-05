<?php

/**
 * ImportJobTracker keeps a bulk job in step with an import phase.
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

use OCA\OpenRegister\BackgroundJob\ImportPreviewRunner;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Service\Import\ImportCancelledException;
use OCA\OpenRegister\Service\Import\ImportJobTracker;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The preview and the write run as bulk-action jobs with progress (D-6).
 */
class ImportJobTrackerTest extends TestCase {

	/** @var BulkJobMapperInterface&MockObject */
	private BulkJobMapperInterface $jobs;

	/** @var array<int, array<string, mixed>> */
	private array $created = [];

	private ImportJobTracker $tracker;

	protected function setUp(): void {
		$this->jobs = $this->createMock(BulkJobMapperInterface::class);
		$this->jobs->method('createFromArray')->willReturnCallback(
			function (array $data): BulkJob {
				$this->created[] = $data;
				$job = new BulkJob();
				$job->hydrate($data);
				$job->setId(31);
				return $job;
			}
		);
		$this->jobs->method('save')->willReturnArgument(0);
		$this->tracker = new ImportJobTracker($this->jobs);
	}

	private function preview(): ImportPreview {
		$preview = new ImportPreview();
		$preview->setUuid('p-1');
		$preview->setSourceName('leerlingen.csv');
		$preview->setSourceHash('abc');
		$preview->setRegisterId(2);
		$preview->setSchemaId(3);
		$preview->setCreatedBy('admin');
		$preview->setPolicy('upsert');
		return $preview;
	}

	public function testThePreviewPhaseOpensARunningFileRowsJob(): void {
		$job = $this->tracker->open($this->preview(), false);

		$this->assertSame(ImportJobTracker::ACTION_PREVIEW, $job->getAction());
		$this->assertSame(BulkJob::SELECTION_FILE_ROWS, $job->getSelectionType());
		$this->assertSame(BulkJob::STATE_RUNNING, $job->getState());
		$this->assertSame('p-1', $this->created[0]['selection']['preview']);
		$this->assertSame('admin', $job->getStartedBy());
	}

	public function testProgressCopiesTheDecisionCounts(): void {
		$preview = $this->preview();
		$job = $this->tracker->open($preview, false);
		$preview->setTotal(200);
		$preview->setProcessed(100);
		$preview->setToCreate(60);
		$preview->setToUpdate(20);
		$preview->setToSkip(15);
		$preview->setToRefuse(5);

		$this->tracker->progress($preview);

		$this->assertSame(200, $job->getTotal());
		$this->assertSame(100, $job->getProcessed());
		$this->assertSame(80, $job->getApplied());
		$this->assertSame(15, $job->getSkipped());
		$this->assertSame(5, $job->getRefused());
	}

	public function testTheWritePhaseCountsTheWrites(): void {
		$preview = $this->preview();
		$preview->setTotal(10);
		$preview->setToSkip(1);
		$preview->setToRefuse(2);
		$preview->setApplied(6);
		$preview->setFailed(1);
		$job = $this->tracker->open($preview, true);

		$closed = $this->tracker->close($preview);

		$this->assertSame(ImportJobTracker::ACTION_COMMIT, $job->getAction());
		$this->assertSame(BulkJob::STATE_COMPLETED, $closed?->getState());
		$this->assertSame(6, $closed?->getApplied());
		$this->assertSame(1, $closed?->getFailed());
		$this->assertSame(10, $closed?->getProcessed());
	}

	public function testACancelAskedOnTheJobStopsTheImportAtItsNextFlush(): void {
		$this->jobs->method('readState')->with(31)->willReturn(BulkJob::STATE_CANCELLING);
		$preview = $this->preview();
		$this->tracker->open($preview, false);

		try {
			$this->tracker->progress($preview);
			$this->fail('A cancelled job must stop the import.');
		} catch (ImportCancelledException $exception) {
			$closed = $this->tracker->close($preview, $exception);
		}

		$this->assertSame(BulkJob::STATE_CANCELLED, $closed->getState());
	}

	public function testAFailedPhaseFailsTheJobAndNamesTheError(): void {
		$preview = $this->preview();
		$this->tracker->open($preview, false);

		$closed = $this->tracker->close($preview, new RuntimeException('unreadable file'));

		$this->assertSame(BulkJob::STATE_FAILED, $closed?->getState());
		$this->assertSame('unreadable file', $closed?->getReport()['error']);
	}

	public function testNothingIsTrackedWithoutAnOpenPhase(): void {
		$this->jobs->expects($this->never())->method('save');

		$this->tracker->progress($this->preview());
		$this->assertNull($this->tracker->close($this->preview()));
	}

	public function testTheRunnerRunsEachPhaseAsATrackedJob(): void {
		$preview = $this->preview();
		$finder = $this->createMock(ImportPreviewFinderInterface::class);
		$finder->method('find')->willReturn($preview);
		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->expects($this->once())->method('runPreview')->willReturn($preview);

		$runner = new ImportPreviewRunner(
			$this->createMock(ITimeFactory::class),
			$finder,
			$service,
			$this->createMock(LoggerInterface::class),
			$this->tracker
		);
		(new ReflectionMethod(ImportPreviewRunner::class, 'run'))->invoke($runner, ['preview_id' => 4]);

		$this->assertCount(1, $this->created);
		$this->assertSame(ImportJobTracker::ACTION_PREVIEW, $this->created[0]['action']);
	}
}
