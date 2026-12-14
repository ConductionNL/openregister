<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ExampleSetRunJob;
use OCA\OpenRegister\BackgroundJob\JobRuntime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetRunJobTest extends TestCase {
	public function testRunPerformsTheQueuedRunInsideABackgroundRun(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->once())->method('runQueued')->with('conduction')
			->willReturnCallback(function (): void {
				$this->assertTrue(ExampleSetBackgroundRun::isOpen());
			});

		$this->invoke(service: $service, argument: ['set' => 'conduction']);

		$this->assertFalse(ExampleSetBackgroundRun::isOpen());
	}

	public function testRunSkipsAnArgumentWithoutASet(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->never())->method('runQueued');

		$this->invoke(service: $service, argument: ['set' => 3]);
	}

	/**
	 * @param array<string, mixed> $argument
	 */
	private function invoke(ExampleSetAdminServiceInterface $service, array $argument): void {
		$runtime = new JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $this->createMock(LoggerInterface::class));
		$job     = new ExampleSetRunJob(runtime: $runtime, service: $service);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}
}
