<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The moment worker runs one bounded firing pass per tick and never lets a failure escape.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\BackgroundJob\CalculationMomentWorker;
use OCA\OpenRegister\BackgroundJob\ConfiguredJobRuntime;
use OCA\OpenRegister\Service\Calculation\Moment\MomentFiring;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the calculation moment worker.
 */
#[CoversClass(CalculationMomentWorker::class)]
final class CalculationMomentWorkerTest extends TestCase {

	private function worker(MomentFiring $firing, LoggerInterface $logger, string $batch = '200'): CalculationMomentWorker {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2027-01-05T17:03:00+00:00'));
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($batch);

		return new CalculationMomentWorker(new ConfiguredJobRuntime($time, $config, $logger), $firing);
	}//end worker()

	private function tick(CalculationMomentWorker $worker): void {
		(new \ReflectionMethod($worker, 'run'))->invoke($worker, null);
	}//end tick()

	public function testATickFiresOneBatchAtTheSchedulerClock(): void {
		$firing = $this->createMock(MomentFiring::class);
		$firing->expects($this->once())->method('fire')->willReturnCallback(
			function (DateTimeImmutable $now, int $batch): array {
				$this->assertSame('2027-01-05T17:03:00+00:00', $now->format(DATE_ATOM));
				$this->assertSame(50, $batch);
				return ['fired' => 2, 'gone' => 0, 'failed' => 0, 'skipped' => 0, 'truncated' => false];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('Fired 2 moment(s)'));

		$this->tick($this->worker($firing, $logger, '50'));
	}//end testATickFiresOneBatchAtTheSchedulerClock()

	public function testAQuietTickLogsNothingAndABadBatchIsAtLeastOne(): void {
		$firing = $this->createMock(MomentFiring::class);
		$firing->expects($this->once())->method('fire')->with($this->anything(), 1)
			->willReturn(['fired' => 0, 'gone' => 0, 'failed' => 0, 'skipped' => 0, 'truncated' => false]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$this->tick($this->worker($firing, $logger, '0'));
	}//end testAQuietTickLogsNothingAndABadBatchIsAtLeastOne()

	public function testAFailingPassIsLoggedNotThrown(): void {
		$firing = $this->createMock(MomentFiring::class);
		$firing->method('fire')->willThrowException(new RuntimeException('db away'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->tick($this->worker($firing, $logger));
		$this->assertSame(CalculationMomentWorker::INTERVAL_SECONDS, 300);
	}//end testAFailingPassIsLoggedNotThrown()
}//end class
