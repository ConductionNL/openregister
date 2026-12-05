<?php

/**
 * Unit tests for QualityAuditScheduleJob.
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
use OCA\OpenRegister\BackgroundJob\QualityAuditScheduleJob;
use OCA\OpenRegister\Service\Quality\QualityAuditService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The hourly run of scheduled quality audits: it runs the audits due on the job's clock,
 * logs how many ran, and never throws a failure into cron.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
 */
class QualityAuditScheduleJobTest extends TestCase {

	/**
	 * The job's clock, 5 Dec 2026 12:00 UTC.
	 */
	private const NOW = 1796472000;

	/** @var QualityAuditService&MockObject */
	private QualityAuditService $audits;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * The job under test.
	 *
	 * @var QualityAuditScheduleJob
	 */
	private QualityAuditScheduleJob $job;

	/**
	 * Set up the job with a fixed clock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$this->audits = $this->createMock(originalClassName: QualityAuditService::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$this->job       = new QualityAuditScheduleJob(time: $time, audits: $this->audits, logger: $this->logger);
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
	 * The pass is scheduled once an hour.
	 *
	 * @return void
	 */
	public function testItRunsOnceAnHour(): void {
		$this->assertSame(expected: 3600, actual: $this->job->getInterval());
	}//end testItRunsOnceAnHour()

	/**
	 * The due audits are asked for "now" on the job's own clock, and a non-empty pass is logged with its count.
	 *
	 * @return void
	 */
	public function testItRunsTheDueAuditsAsOfTheJobsClockAndLogsTheCount(): void {
		$this->audits->expects($this->once())
			->method('runDue')
			->with($this->callback(callback: static fn (DateTimeImmutable $now): bool => $now->getTimestamp() === self::NOW))
			->willReturn(3);
		$this->logger->expects($this->once())
			->method('info')
			->with($this->stringContains(string: 'Ran 3 scheduled quality audits.'));
		$this->logger->expects($this->never())->method('warning');

		$this->runJob();
	}//end testItRunsTheDueAuditsAsOfTheJobsClockAndLogsTheCount()

	/**
	 * A pass that ran no audit stays quiet.
	 *
	 * @return void
	 */
	public function testAnEmptyPassLogsNothing(): void {
		$this->audits->method('runDue')->willReturn(0);
		$this->logger->expects($this->never())->method('info');
		$this->logger->expects($this->never())->method('warning');

		$this->runJob();
	}//end testAnEmptyPassLogsNothing()

	/**
	 * A failing pass is logged as a warning and swallowed, so cron carries on.
	 *
	 * @return void
	 */
	public function testAFailingPassIsLoggedNotThrown(): void {
		$this->audits->method('runDue')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains(string: '[QualityAuditSchedule] Pass failed: database gone'));
		$this->logger->expects($this->never())->method('info');

		$this->runJob();
	}//end testAFailingPassIsLoggedNotThrown()
}//end class
