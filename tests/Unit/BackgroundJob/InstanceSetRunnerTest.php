<?php

/**
 * InstanceSetRunner: one instance set bulk job, run as the administrator who started it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\InstanceSetRunner;
use OCA\OpenRegister\Service\Import\InstanceSetActor;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The runner's four outcomes: no job id, a job that is gone, a starter who is gone, and the run itself.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\InstanceSetRunner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Import\InstanceSetActor::class)]
class InstanceSetRunnerTest extends TestCase {

	/**
	 * The jobs service.
	 *
	 * @var InstanceSetJobs&MockObject
	 */
	private InstanceSetJobs&MockObject $jobs;

	/**
	 * The user manager.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The session the job acts in.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The runner under test.
	 *
	 * @var InstanceSetRunner
	 */
	private InstanceSetRunner $runner;

	/**
	 * Build the runner on mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->jobs    = $this->createMock(InstanceSetJobs::class);
		$this->users   = $this->createMock(IUserManager::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->runner  = new InstanceSetRunner(
			new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $this->logger),
			new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun(jobs: $this->jobs, actor: new InstanceSetActor(userManager: $this->users, userSession: $this->session))
		);
	}//end setUp()

	/**
	 * Run the job with this argument.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function runWith(array $argument): void {
		(new ReflectionMethod($this->runner, 'run'))->invoke($this->runner, $argument);
	}//end runWith()

	/**
	 * Without a job id nothing is looked up, and the error is logged.
	 *
	 * @return void
	 */
	public function testAMissingJobIdIsLoggedAndNothingRuns(): void {
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('Missing job_id'));
		$this->jobs->expects($this->never())->method('runnable');

		$this->runWith([]);
	}//end testAMissingJobIdIsLoggedAndNothingRuns()

	/**
	 * A job that is gone or no longer running is a warning naming it, and nothing runs.
	 *
	 * @return void
	 */
	public function testAJobThatIsGoneIsAWarning(): void {
		$this->jobs->expects($this->once())->method('runnable')->with(12)->willReturn(null);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('Job 12 is gone or not running'));
		$this->jobs->expects($this->never())->method('run');
		$this->session->expects($this->never())->method('setUser');

		$this->runWith(['job_id' => '12']);
	}//end testAJobThatIsGoneIsAWarning()

	/**
	 * A job whose starting administrator no longer exists fails with that reason and never runs.
	 *
	 * @return void
	 */
	public function testAJobWhoseStarterIsGoneFails(): void {
		$this->jobs->method('runnable')->willReturn(['id' => 12, 'startedBy' => 'beheerder']);
		$this->users->expects($this->once())->method('get')->with('beheerder')->willReturn(null);
		$this->jobs->expects($this->once())->method('fail')
			->with(12, 'The administrator who started this job no longer exists.');
		$this->jobs->expects($this->never())->method('run');
		$this->session->expects($this->never())->method('setUser');

		$this->runWith(['job_id' => 12]);
	}//end testAJobWhoseStarterIsGoneFails()

	/**
	 * The job runs as its starter, and the session is cleared afterwards.
	 *
	 * @return void
	 */
	public function testTheJobRunsAsItsStarterAndTheSessionIsCleared(): void {
		$job  = ['id' => 12, 'startedBy' => 'beheerder'];
		$user = $this->createMock(IUser::class);
		$this->jobs->method('runnable')->willReturn($job);
		$this->users->method('get')->willReturn($user);
		$sessionUsers = [];
		$this->session->method('setUser')->willReturnCallback(
			static function (?IUser $set) use (&$sessionUsers): void {
				$sessionUsers[] = $set;
			}
		);
		$this->jobs->expects($this->once())->method('run')->with($job)->willReturnCallback(
			function () use (&$sessionUsers, $user): array {
				// While it runs, the session is the starter's.
				$this->assertSame([$user], $sessionUsers);
				return [];
			}
		);

		$this->runWith(['job_id' => 12]);

		$this->assertSame([$user, null], $sessionUsers);
	}//end testTheJobRunsAsItsStarterAndTheSessionIsCleared()

	/**
	 * A run that throws still clears the session.
	 *
	 * @return void
	 */
	public function testAFailingRunStillClearsTheSession(): void {
		$user = $this->createMock(IUser::class);
		$this->jobs->method('runnable')->willReturn(['id' => 12, 'startedBy' => 'beheerder']);
		$this->users->method('get')->willReturn($user);
		$sessionUsers = [];
		$this->session->method('setUser')->willReturnCallback(
			static function (?IUser $set) use (&$sessionUsers): void {
				$sessionUsers[] = $set;
			}
		);
		$this->jobs->method('run')->willThrowException(new RuntimeException('serialisation failed'));

		try {
			$this->runWith(['job_id' => 12]);
			$this->fail('The failure should reach the job runner.');
		} catch (RuntimeException $failure) {
			$this->assertSame('serialisation failed', $failure->getMessage());
		}

		$this->assertSame([$user, null], $sessionUsers);
	}//end testAFailingRunStillClearsTheSession()
}//end class
