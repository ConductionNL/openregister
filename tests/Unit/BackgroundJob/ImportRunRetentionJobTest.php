<?php

/**
 * Unit tests for ImportRunRetentionJob.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\BackgroundJob\ImportRunRetentionJob;
use OCA\OpenRegister\Service\Import\ImportRunRetention;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The daily prune of import run detail: it runs once a day on the job's clock,
 * logs what it pruned, and never throws a failure into cron.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-detail-is-pruned-while-the-run-survives-req-rcn-007
 */
class ImportRunRetentionJobTest extends TestCase {

	/**
	 * The job's clock, 5 Dec 2026 12:00 UTC.
	 */
	private const NOW = 1796472000;

	/** @var ImportRunRetention&MockObject */
	private ImportRunRetention $retention;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * The job under test.
	 *
	 * @var ImportRunRetentionJob
	 */
	private ImportRunRetentionJob $job;

	/**
	 * Set up the job with a fixed clock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$this->retention = $this->createMock(originalClassName: ImportRunRetention::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$this->job       = new ImportRunRetentionJob(time: $time, retention: $this->retention, logger: $this->logger);
	}//end setUp()

	/**
	 * Run the protected run() as cron would.
	 *
	 * @return void
	 */
	private function runJob(): void {
		$run = new ReflectionMethod($this->job, 'run');
		$run->invoke($this->job, null);
	}//end runJob()

	/**
	 * The pass is scheduled once a day.
	 *
	 * @return void
	 */
	public function testItRunsOnceADay(): void {
		$this->assertSame(expected: 86400, actual: $this->job->getInterval());
	}//end testItRunsOnceADay()

	/**
	 * The prune is asked for "now" on the job's own clock, and a non-empty pass is logged with its count.
	 *
	 * @return void
	 */
	public function testItPrunesAsOfTheJobsClockAndLogsTheCount(): void {
		$this->retention->expects($this->once())
			->method('prune')
			->with($this->callback(callback: static fn (DateTimeImmutable $now): bool => $now->getTimestamp() === self::NOW))
			->willReturn(3);
		$this->logger->expects($this->once())
			->method('info')
			->with($this->stringContains(string: 'Pruned the row detail of 3 import runs.'));
		$this->logger->expects($this->never())->method('warning');

		$this->runJob();
	}//end testItPrunesAsOfTheJobsClockAndLogsTheCount()

	/**
	 * A pass that pruned nothing stays quiet.
	 *
	 * @return void
	 */
	public function testAnEmptyPassLogsNothing(): void {
		$this->retention->method('prune')->willReturn(0);
		$this->logger->expects($this->never())->method('info');
		$this->logger->expects($this->never())->method('warning');

		$this->runJob();
	}//end testAnEmptyPassLogsNothing()

	/**
	 * A failing prune is logged as a warning and swallowed, so cron carries on.
	 *
	 * @return void
	 */
	public function testAFailingPassIsLoggedNotThrown(): void {
		$this->retention->method('prune')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains(string: '[ImportRunRetention] Pass failed: database gone'));
		$this->logger->expects($this->never())->method('info');

		$this->runJob();
	}//end testAFailingPassIsLoggedNotThrown()
}//end class
