<?php

/**
 * Tests for ExampleSetConfigTriggerJob, the cron leg of the system-config example-set trigger.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ExampleSetConfigTriggerJob;
use OCA\OpenRegister\BackgroundJob\JobRuntime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigTrigger;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(ExampleSetConfigTriggerJob::class)]
#[UsesClass(JobRuntime::class)]
final class ExampleSetConfigTriggerJobTest extends TestCase {
	private ExampleSetConfigTrigger&MockObject $trigger;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->trigger = $this->createMock(ExampleSetConfigTrigger::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	public function testEachSetOfTheTickIsLogged(): void {
		$this->trigger->expects(self::once())->method('tick')->willReturn(['zuiddrecht' => 'queued']);
		$this->logger->expects(self::once())->method('info')->with('[ExampleSetConfigTriggerJob] Configured example set: queued', ['set' => 'zuiddrecht']);
		$this->logger->expects(self::never())->method('error');

		$this->runJob();
	}

	public function testAFailedTickIsLoggedAndDoesNotThrow(): void {
		$this->trigger->method('tick')->willThrowException(new RuntimeException('config unreadable'));
		$this->logger->expects(self::once())->method('error')
			->with('[ExampleSetConfigTriggerJob] The example-set config trigger failed', ['exception' => 'config unreadable']);

		$this->runJob();
	}

	public function testTheJobRunsEveryFiveMinutes(): void {
		self::assertSame(300, $this->job()->getInterval());
	}

	private function job(): ExampleSetConfigTriggerJob {
		return new ExampleSetConfigTriggerJob(new JobRuntime($this->createMock(ITimeFactory::class), $this->logger), $this->trigger);
	}

	private function runJob(): void {
		$job = $this->job();
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}
}
