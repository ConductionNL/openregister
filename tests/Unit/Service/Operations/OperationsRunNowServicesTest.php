<?php

/**
 * Starting a job by hand: whether the job list has it, building it, and recording the run as manual.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use OCA\OpenRegister\Service\Operations\JobRunRecorder;
use OCA\OpenRegister\Service\Operations\JobRunStart;
use OCA\OpenRegister\Service\Operations\OperationsRunNowServices;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for {@see OperationsRunNowServices}.
 */
class OperationsRunNowServicesTest extends TestCase {

	/**
	 * The services over this job list and container, with a recorder that runs the work and keeps the start.
	 *
	 * @param IJobList           $jobList   The job list.
	 * @param ContainerInterface $container The container that builds the job.
	 * @param JobRunStart|null   $recorded  Set to the start the recorder was given.
	 *
	 * @return OperationsRunNowServices The services.
	 */
	private function services(IJobList $jobList, ContainerInterface $container, ?JobRunStart &$recorded = null): OperationsRunNowServices {
		$recorder = $this->createMock(JobRunRecorder::class);
		$recorder->method('around')->willReturnCallback(
			function (JobRunStart $start, callable $work) use (&$recorded): mixed {
				$recorded = $start;
				return $work();
			}
		);

		return new OperationsRunNowServices($jobList, $container, $recorder);
	}

	public function testARegisteredJobIsRegisteredAndAFailingListSaysNo(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('has')->willReturnCallback(
			static function (string $class, mixed $argument): bool {
				if ($class === 'Broken\\Job') {
					throw new RuntimeException('database gone');
				}

				return $class === 'Acme\\NightlyJob' && $argument === null;
			}
		);
		$services = $this->services($jobList, $this->createMock(ContainerInterface::class));

		$this->assertTrue($services->isRegistered(class: 'Acme\\NightlyJob'));
		$this->assertFalse($services->isRegistered(class: 'Acme\\Other'));
		$this->assertFalse($services->isRegistered(class: 'Broken\\Job'));
	}

	public function testStartingByHandStartsTheJobOnceAsAManualRunByTheActor(): void {
		$jobList = $this->createMock(IJobList::class);
		$job     = $this->createMock(IJob::class);
		$job->expects($this->once())->method('start')->with($jobList);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('Acme\\NightlyJob')->willReturn($job);

		$recorded = null;
		$this->services($jobList, $container, $recorded)->startByHand(class: 'Acme\\NightlyJob', actor: 'noor');

		$this->assertSame('Acme\\NightlyJob', $recorded->jobClass);
		$this->assertSame(JobRun::CAUSE_MANUAL, $recorded->context->cause);
		$this->assertSame('noor', $recorded->context->actor);
	}

	public function testAClassTheContainerCannotBuildIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no such class'));

		try {
			$this->services($this->createMock(IJobList::class), $container)->startByHand(class: 'Gone\\Job', actor: 'noor');
			$this->fail('An unbuildable job was started.');
		} catch (JobRunRefusedException $refusal) {
			$this->assertSame('This job could not be built: no such class', $refusal->getMessage());
			$this->assertSame('unresolvable', $refusal->getReason());
		}
	}

	public function testAClassThatIsNoBackgroundJobIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		try {
			$this->services($this->createMock(IJobList::class), $container)->startByHand(class: 'Evil\\Payload', actor: 'noor');
			$this->fail('A class that is no job was started.');
		} catch (JobRunRefusedException $refusal) {
			$this->assertSame('The class "Evil\\Payload" is not a background job.', $refusal->getMessage());
			$this->assertSame('not-a-job', $refusal->getReason());
		}
	}
}//end class
