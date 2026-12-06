<?php

/**
 * Unit tests for ObjectIndexBackfillJob.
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

use OCA\OpenRegister\BackgroundJob\ObjectIndexBackfillJob;
use OCA\OpenRegister\Db\ObjectIndexBackfill;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The object index backfill in cron: every ten minutes it continues an
 * incomplete backfill within a four-minute budget, does nothing once the index
 * is complete, and logs a failure instead of throwing it into cron.
 */
class ObjectIndexBackfillJobTest extends TestCase {

	/** @var ObjectIndexBackfill&MockObject */
	private ObjectIndexBackfill $backfill;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * The job under test.
	 *
	 * @var ObjectIndexBackfillJob
	 */
	private ObjectIndexBackfillJob $job;

	/**
	 * Set up the job with a container that resolves the backfill and the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->backfill = $this->createMock(originalClassName: ObjectIndexBackfill::class);
		$this->logger   = $this->createMock(originalClassName: LoggerInterface::class);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[ObjectIndexBackfill::class, $this->backfill],
				[LoggerInterface::class, $this->logger],
			]
		);

		$this->job = new ObjectIndexBackfillJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			container: $container
		);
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
	 * The job comes round every ten minutes.
	 *
	 * @return void
	 */
	public function testItRunsEveryTenMinutes(): void {
		$this->assertSame(expected: 600, actual: $this->job->getInterval());
	}//end testItRunsEveryTenMinutes()

	/**
	 * An incomplete index is continued within the four-minute budget.
	 *
	 * @return void
	 */
	public function testAnIncompleteIndexIsContinuedWithinTheBudget(): void {
		$this->backfill->method('isComplete')->willReturn(false);
		$this->backfill->expects($this->once())->method('run')->with(240.0)->willReturn([]);
		$this->logger->expects($this->never())->method('error');

		$this->runJob();
	}//end testAnIncompleteIndexIsContinuedWithinTheBudget()

	/**
	 * A complete index is left alone.
	 *
	 * @return void
	 */
	public function testACompleteIndexIsLeftAlone(): void {
		$this->backfill->method('isComplete')->willReturn(true);
		$this->backfill->expects($this->never())->method('run');

		$this->runJob();
	}//end testACompleteIndexIsLeftAlone()

	/**
	 * A failing backfill is logged as an error and swallowed, so cron carries on.
	 *
	 * @return void
	 */
	public function testAFailingBackfillIsLoggedNotThrown(): void {
		$this->backfill->method('isComplete')->willReturn(false);
		$this->backfill->method('run')->willThrowException(new RuntimeException('table locked'));
		$this->logger->expects($this->once())
			->method('error')
			->with('[ObjectIndexBackfillJob] table locked');

		$this->runJob();
	}//end testAFailingBackfillIsLoggedNotThrown()
}//end class
