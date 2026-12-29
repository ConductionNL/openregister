<?php

/**
 * Unit tests for the daily audit archive job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\AuditArchiveJob;
use OCA\OpenRegister\Service\Audit\AuditArchiveMover;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The job runs the mover, logs what it moved, and logs a failure instead of throwing.
 */
#[CoversClass(AuditArchiveJob::class)]
final class AuditArchiveJobTest extends TestCase {

	/**
	 * A run that moves rows logs how many.
	 *
	 * @return void
	 */
	public function testARunLogsTheRowsItMoved(): void {
		$mover = $this->createMock(AuditArchiveMover::class);
		$mover->expects($this->once())->method('run')->willReturn(42);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('Archived 42 audit rows'));
		$logger->expects($this->never())->method('error');

		$this->runJob(mover: $mover, logger: $logger);
	}//end testARunLogsTheRowsItMoved()

	/**
	 * A failed run is logged, not thrown, so the next run tries again.
	 *
	 * @return void
	 */
	public function testAFailedRunIsLogged(): void {
		$mover = $this->createMock(AuditArchiveMover::class);
		$mover->method('run')->willThrowException(new \RuntimeException('deadlock'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('deadlock'));

		$this->runJob(mover: $mover, logger: $logger);
	}//end testAFailedRunIsLogged()

	/**
	 * Run the job once.
	 *
	 * @param AuditArchiveMover $mover  The mover.
	 * @param LoggerInterface   $logger The logger.
	 *
	 * @return void
	 */
	private function runJob(AuditArchiveMover $mover, LoggerInterface $logger): void {
		$job = new AuditArchiveJob($this->createMock(ITimeFactory::class), $mover, $logger);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()
}//end class
