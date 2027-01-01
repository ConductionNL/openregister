<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ExampleSetRunJob;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetRunJobTest extends TestCase {
	public function testRunPerformsTheQueuedRunInsideABackgroundRun(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->once())->method('runQueued')->with('conduction')
			->willReturnCallback(function (): void {
				$this->assertTrue((new ExampleSetBackgroundRun())->isOpen());
			});

		$this->invoke(service: $service, argument: ['set' => 'conduction']);

		$this->assertFalse((new ExampleSetBackgroundRun())->isOpen());
	}

	public function testRunSkipsAnArgumentWithoutASet(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->never())->method('runQueued');

		$this->invoke(service: $service, argument: ['set' => 3]);
	}

	public function testRunDefersToAFreshCronProcessWhenThisOneAlreadyHoldsMuchMemory(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->never())->method('runQueued');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('scheduleAfter')
			->with(ExampleSetRunJob::class, 1000 + ExampleSetRunJob::DEFER_SECONDS, ['set' => 'zuiddrecht', 'deferrals' => 2]);

		$this->invoke(service: $service, argument: ['set' => 'zuiddrecht', 'deferrals' => 1], jobs: $jobs, used: PHP_INT_MAX, limit: '512M');
	}

	public function testRunGoesAheadAfterTheLastDeferral(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->once())->method('runQueued')->with('zuiddrecht');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('scheduleAfter');

		$this->invoke(service: $service, argument: ['set' => 'zuiddrecht', 'deferrals' => ExampleSetRunJob::MAX_DEFERRALS], jobs: $jobs, used: PHP_INT_MAX, limit: '512M');
	}

	public function testShouldDeferAboveAQuarterOfTheLimitOnly(): void {
		$limit = 512 * 1024 * 1024;
		$this->assertFalse(ExampleSetRunJob::shouldDefer(memory: ['used' => 100 * 1024 * 1024, 'limit' => $limit], deferrals: 0));
		$this->assertTrue(ExampleSetRunJob::shouldDefer(memory: ['used' => 200 * 1024 * 1024, 'limit' => $limit], deferrals: 0));
		$this->assertFalse(ExampleSetRunJob::shouldDefer(memory: ['used' => 200 * 1024 * 1024, 'limit' => -1], deferrals: 0));
		$this->assertFalse(ExampleSetRunJob::shouldDefer(memory: ['used' => 200 * 1024 * 1024, 'limit' => $limit], deferrals: ExampleSetRunJob::MAX_DEFERRALS));
	}

	public function testDeferralsStayWithinTheAbandonedRunThreshold(): void {
		$this->assertLessThan(
			\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigTrigger::ABANDONED_AFTER,
			ExampleSetRunJob::MAX_DEFERRALS * ExampleSetRunJob::DEFER_SECONDS
		);
	}

	public function testLimitBytesReadsIniNotation(): void {
		$this->assertSame(512 * 1024 * 1024, ExampleSetRunJob::limitBytes(limit: '512M'));
		$this->assertSame(1024 ** 3, ExampleSetRunJob::limitBytes(limit: '1G'));
		$this->assertSame(2048, ExampleSetRunJob::limitBytes(limit: '2k'));
		$this->assertSame(-1, ExampleSetRunJob::limitBytes(limit: '-1'));
		$this->assertSame(1000, ExampleSetRunJob::limitBytes(limit: '1000'));
	}

	/**
	 * @param array<string, mixed> $argument
	 */
	private function invoke(ExampleSetAdminServiceInterface $service, array $argument, ?IJobList $jobs=null, int $used=0, string $limit='512M'): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		$job = new class(time: $time, logger: $this->createMock(LoggerInterface::class), service: $service, jobs: ($jobs ?? $this->createMock(IJobList::class)), used: $used, limit: $limit) extends ExampleSetRunJob {
			public function __construct(ITimeFactory $time, LoggerInterface $logger, ExampleSetAdminServiceInterface $service, IJobList $jobs, private int $used, private string $limit) {
				parent::__construct(
					runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $time, logger: $logger),
					services: new \OCA\OpenRegister\BackgroundJob\Support\ExampleSetRunServices(service: $service, jobs: $jobs)
				);
			}

			protected function memoryInUse(): int {
				return $this->used;
			}

			protected function memoryLimit(): string {
				return $this->limit;
			}
		};
		// The limit comes from memoryLimit(), not ini_set(): lowering the real limit below what the suite already holds is refused with a warning.
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}
}
