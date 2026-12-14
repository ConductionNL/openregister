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
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Import\ImportCancelledException;
use OCA\OpenRegister\Service\Import\ImportJobTracker;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The preview and the write run as bulk-action jobs with progress (D-6).
 */
class ImportJobTrackerTest extends TestCase {

	private InMemoryRunRecords $records;

	private ImportJobTracker $tracker;

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
		$this->tracker = new ImportJobTracker($this->records);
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

		$this->assertSame(ImportJobTracker::ACTION_PREVIEW, $job['action']);
		$this->assertSame(RunRecordsInterface::SELECTION_FILE_ROWS, $job['selectionType']);
		$this->assertSame(RunRecordsInterface::STATE_RUNNING, $job['state']);
		$this->assertSame('p-1', $job['selection']['preview']);
		$this->assertSame('admin', $job['startedBy']);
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
		$job = $this->records->find($job['id']);

		$this->assertSame(200, $job['total']);
		$this->assertSame(100, $job['processed']);
		$this->assertSame(80, $job['applied']);
		$this->assertSame(15, $job['skipped']);
		$this->assertSame(5, $job['refused']);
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

		$this->assertSame(ImportJobTracker::ACTION_COMMIT, $job['action']);
		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $closed['state']);
		$this->assertSame(6, $closed['applied']);
		$this->assertSame(1, $closed['failed']);
		$this->assertSame(10, $closed['processed']);
	}

	public function testACancelAskedOnTheJobStopsTheImportAtItsNextFlush(): void {
		$preview = $this->preview();
		$job = $this->tracker->open($preview, false);
		$this->records->records[$job['id']]['state'] = RunRecordsInterface::STATE_CANCELLING;

		try {
			$this->tracker->progress($preview);
			$this->fail('A cancelled job must stop the import.');
		} catch (ImportCancelledException $exception) {
			$closed = $this->tracker->close($preview, $exception);
		}

		$this->assertSame(RunRecordsInterface::STATE_CANCELLED, $closed['state']);
	}

	public function testAFailedPhaseFailsTheJobAndNamesTheError(): void {
		$preview = $this->preview();
		$this->tracker->open($preview, false);

		$closed = $this->tracker->close($preview, new RuntimeException('unreadable file'));

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $closed['state']);
		$this->assertSame('unreadable file', $closed['report']['error']);
	}

	public function testNothingIsTrackedWithoutAnOpenPhase(): void {
		$this->tracker->progress($this->preview());
		$this->assertNull($this->tracker->close($this->preview()));
		$this->assertSame(0, $this->records->saves);
	}

	public function testTheRunnerRunsEachPhaseAsATrackedJob(): void {
		$preview = $this->preview();
		$finder = $this->createMock(ImportPreviewFinderInterface::class);
		$finder->method('find')->willReturn($preview);
		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->expects($this->once())->method('runPreview')->willReturn($preview);

		$runner = new ImportPreviewRunner(
			$this->createMock(ITimeFactory::class),
			new \OCA\OpenRegister\BackgroundJob\Support\ImportPreviewJobServices($finder, $service, $this->createMock(LoggerInterface::class), $this->tracker)
		);
		(new ReflectionMethod(ImportPreviewRunner::class, 'run'))->invoke($runner, ['preview_id' => 4]);

		$this->assertCount(1, $this->records->records);
		$this->assertSame(ImportJobTracker::ACTION_PREVIEW, $this->records->records[1]['action']);
		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $this->records->records[1]['state']);
	}
}
