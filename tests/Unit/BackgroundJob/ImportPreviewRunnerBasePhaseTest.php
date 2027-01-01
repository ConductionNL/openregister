<?php

/**
 * ImportPreviewRunner's `base` phase: a confirmed whole base is written as the
 * administrator who confirmed it, and the session is cleared afterwards.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ImportPreviewRunner;
use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The base phase of the import runner.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\ImportPreviewRunner::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\BaseImportJobServices::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\ImportPreviewJobServices::class)]
class ImportPreviewRunnerBasePhaseTest extends TestCase {

	/**
	 * The base run.
	 *
	 * @var BaseImportRun&MockObject
	 */
	private BaseImportRun&MockObject $baseRun;

	/**
	 * The preview finder; the base phase never reads a preview.
	 *
	 * @var ImportPreviewFinderInterface&MockObject
	 */
	private ImportPreviewFinderInterface&MockObject $finder;

	/**
	 * The user manager.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Every user the session was set to, in order.
	 *
	 * @var list<IUser|null>
	 */
	private array $sessionUsers = [];

	/**
	 * Mocks for the base phase.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->baseRun = $this->createMock(BaseImportRun::class);
		$this->finder  = $this->createMock(ImportPreviewFinderInterface::class);
		$this->users   = $this->createMock(IUserManager::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->finder->expects($this->never())->method('find');
	}//end setUp()

	/**
	 * Run the job with this argument, with or without the base run wired.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 * @param bool                 $wired    Whether the base run is available.
	 *
	 * @return void
	 */
	private function runWith(array $argument, bool $wired=true): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('setUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->sessionUsers[] = $user;
			}
		);
		$runner = new ImportPreviewRunner(
			time: $this->createMock(ITimeFactory::class),
			services: new \OCA\OpenRegister\BackgroundJob\Support\ImportPreviewJobServices(
				previewMapper: $this->finder,
				service: $this->createMock(ImportPreviewServiceInterface::class),
				logger: $this->logger
			),
			base: ($wired === true ? new \OCA\OpenRegister\BackgroundJob\Support\BaseImportJobServices(baseRun: $this->baseRun, userManager: $this->users, userSession: $session) : null)
		);
		(new ReflectionMethod($runner, 'run'))->invoke($runner, $argument);
	}//end runWith()

	/**
	 * Without the base run nothing happens: no preview is read and no session is set.
	 *
	 * @return void
	 */
	public function testWithoutTheBaseRunNothingHappens(): void {
		$this->runWith(['phase' => 'base', 'job_id' => 3], wired: false);

		$this->assertSame([], $this->sessionUsers);
	}//end testWithoutTheBaseRunNothingHappens()

	/**
	 * A base job that is gone or no longer running is a warning naming it.
	 *
	 * @return void
	 */
	public function testAJobThatIsGoneIsAWarning(): void {
		$this->baseRun->expects($this->once())->method('runnable')->with(3)->willReturn(null);
		$this->baseRun->expects($this->never())->method('run');
		$this->logger->expects($this->once())->method('warning')
			->with('[ImportPreviewRunner] Base import job 3 is gone or not running');

		$this->runWith(['phase' => 'base', 'job_id' => '3']);

		$this->assertSame([], $this->sessionUsers);
	}//end testAJobThatIsGoneIsAWarning()

	/**
	 * The base is written as the administrator who confirmed it, then the session is cleared.
	 *
	 * @return void
	 */
	public function testTheBaseIsWrittenAsItsStarter(): void {
		$job  = ['id' => 3, 'startedBy' => 'beheerder'];
		$user = $this->createMock(IUser::class);
		$this->baseRun->method('runnable')->willReturn($job);
		$this->users->expects($this->once())->method('get')->with('beheerder')->willReturn($user);
		$this->baseRun->expects($this->once())->method('run')->with($job, $user)->willReturnCallback(
			function () use ($user): array {
				$this->assertSame([$user], $this->sessionUsers);
				return [];
			}
		);

		$this->runWith(['phase' => 'base', 'job_id' => 3]);

		$this->assertSame([$user, null], $this->sessionUsers);
	}//end testTheBaseIsWrittenAsItsStarter()

	/**
	 * A write that fails still clears the session.
	 *
	 * @return void
	 */
	public function testAFailingWriteStillClearsTheSession(): void {
		$user = $this->createMock(IUser::class);
		$this->baseRun->method('runnable')->willReturn(['id' => 3, 'startedBy' => 'beheerder']);
		$this->users->method('get')->willReturn($user);
		$this->baseRun->method('run')->willThrowException(new RuntimeException('table locked'));

		try {
			$this->runWith(['phase' => 'base', 'job_id' => 3]);
			$this->fail('The failure should reach the job runner.');
		} catch (RuntimeException $failure) {
			$this->assertSame('table locked', $failure->getMessage());
		}

		$this->assertSame([$user, null], $this->sessionUsers);
	}//end testAFailingWriteStillClearsTheSession()
}//end class
