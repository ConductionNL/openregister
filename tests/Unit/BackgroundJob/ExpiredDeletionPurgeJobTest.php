<?php

/**
 * Tests for the daily purge job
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\BackgroundJob\ExpiredDeletionPurgeJob;
use OCA\OpenRegister\Service\Deletion\ExpiredDeletionPurge;
use OCA\OpenRegister\Service\Deletion\PurgeJobRuntime;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The job sweeps at the clock's time and logs what went and what stayed.
 */
class ExpiredDeletionPurgeJobTest extends TestCase {
	/**
	 * One run sweeps once, at the clock's moment, and logs the counts.
	 *
	 * @return void
	 */
	public function testARunSweepsAtTheClocksMomentAndLogsTheCounts(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1798329600);
		$purge = $this->createMock(originalClassName: ExpiredDeletionPurge::class);
		$purge->expects($this->once())->method('sweep')
			->with(new DateTimeImmutable('@1798329600'))
			->willReturn(['purged' => 4, 'refused' => ['held' => 'under legal hold']]);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains(string: 'purged {purged}'),
			['purged' => 4, 'kept' => 1, 'refused' => ['held' => 'under legal hold']]
		);

		$job = new ExpiredDeletionPurgeJob(time: $time, runtime: new PurgeJobRuntime(purge: $purge, logger: $logger));
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);
	}//end testARunSweepsAtTheClocksMomentAndLogsTheCounts()
}//end class
