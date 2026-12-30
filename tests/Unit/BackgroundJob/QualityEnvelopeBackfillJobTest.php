<?php

/**
 * Unit tests for QualityEnvelopeBackfillJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\QualityEnvelopeBackfillJob;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfillSweep;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The sweep runs daily until it has finished once.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillJobTest extends TestCase {
	/**
	 * The sweep.
	 *
	 * @var QualityEnvelopeBackfillSweep&MockObject
	 */
	private QualityEnvelopeBackfillSweep&MockObject $sweep;

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The job under test.
	 *
	 * @var QualityEnvelopeBackfillJob
	 */
	private QualityEnvelopeBackfillJob $job;

	/**
	 * Build the job over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sweep = $this->createMock(originalClassName: QualityEnvelopeBackfillSweep::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[QualityEnvelopeBackfillSweep::class, $this->sweep],
				[LoggerInterface::class, $this->logger],
			]
		);
		$this->job = new QualityEnvelopeBackfillJob(time: $this->createMock(originalClassName: ITimeFactory::class), appConfig: $this->appConfig, container: $container);
	}//end setUp()

	/**
	 * Run the protected run() as cron would.
	 *
	 * @return void
	 */
	private function runJob(): void {
		(new ReflectionMethod($this->job, 'run'))->invoke($this->job, null);
	}//end runJob()

	/**
	 * The job comes round once a day.
	 *
	 * @return void
	 */
	public function testItRunsDaily(): void {
		$this->assertSame(expected: 86400, actual: $this->job->getInterval());
	}//end testItRunsDaily()

	/**
	 * A sweep that finishes sets the done flag.
	 *
	 * @return void
	 */
	public function testAFinishedSweepIsMarkedDone(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->sweep->expects($this->once())->method('all')->willReturn(4);
		$this->appConfig->expects($this->once())->method('setValueBool')->with('openregister', QualityEnvelopeBackfillJob::DONE, true);

		$this->runJob();
	}//end testAFinishedSweepIsMarkedDone()

	/**
	 * Once done, the job does nothing but read the flag.
	 *
	 * @return void
	 */
	public function testADoneSweepIsNotRunAgain(): void {
		$this->appConfig->method('getValueBool')->willReturn(true);
		$this->sweep->expects($this->never())->method('all');
		$this->appConfig->expects($this->never())->method('setValueBool');

		$this->runJob();
	}//end testADoneSweepIsNotRunAgain()

	/**
	 * A failing sweep is logged and not marked done, so the next day tries again.
	 *
	 * @return void
	 */
	public function testAFailedSweepIsLoggedAndTriedAgain(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->sweep->method('all')->willThrowException(new RuntimeException('database gone'));
		$this->appConfig->expects($this->never())->method('setValueBool');
		$this->logger->expects($this->once())->method('error')->with($this->stringContains(string: 'database gone'));

		$this->runJob();
	}//end testAFailedSweepIsLoggedAndTriedAgain()
}//end class
