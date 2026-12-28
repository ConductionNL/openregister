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

		$job = new ExpiredDeletionPurgeJob(time: $time, purge: $purge, logger: $logger);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);
	}//end testARunSweepsAtTheClocksMomentAndLogsTheCounts()
	/**
	 * A run that keeps many rows logs the counts and only the first ten refused uuids.
	 *
	 * @return void
	 */
	public function testTheLogNamesAtMostTenKeptRows(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1798329600);
		$refused = [];
		foreach (range(1, 25) as $n) {
			$refused['row-'.$n] = 'under legal hold';
		}

		$purge = $this->createMock(originalClassName: ExpiredDeletionPurge::class);
		$purge->method('sweep')->willReturn(['purged' => 0, 'refused' => $refused]);
		$logged = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged = $context;
			}
		);

		$job = new ExpiredDeletionPurgeJob(time: $time, purge: $purge, logger: $logger);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		$this->assertSame(expected: 25, actual: $logged['kept']);
		$this->assertSame(
			expected: array_map(static fn (int $n): string => 'row-'.$n, range(1, ExpiredDeletionPurgeJob::LOGGED_REFUSALS)),
			actual: array_keys($logged['refused'])
		);
	}//end testTheLogNamesAtMostTenKeptRows()
}//end class
