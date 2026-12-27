<?php

/**
 * InstanceSetController: only an administrator serialises, downloads or loads a set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\InstanceSetRunner;
use OCA\OpenRegister\Controller\InstanceSetController;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The admin gate and the three endpoints (REQ-IPC-005).
 */
final class InstanceSetControllerTest extends TestCase {

	/** @var InstanceSetJobs&MockObject */
	private InstanceSetJobs $jobs;

	/** @var IRequest&MockObject */
	private IRequest $request;

	protected function setUp(): void {
		$this->jobs = $this->createMock(InstanceSetJobs::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(bool $admin): InstanceSetController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('beheer')->willReturn($admin);

		return new InstanceSetController($this->request, $session, $groups, $this->jobs);
	}

	public function testANonAdministratorIsRefusedEverything(): void {
		$this->jobs->expects($this->never())->method($this->anything());
		$controller = $this->controller(false);

		$this->assertSame(403, $controller->serialise()->getStatus());
		$this->assertSame(403, $controller->load()->getStatus());
		$this->assertSame(403, $controller->download(1)->getStatus());
	}

	public function testAnAdministratorQueuesASerialisation(): void {
		$this->jobs->expects($this->once())->method('queueSerialise')->with('beheer')->willReturn(['id' => 1]);

		$this->assertSame(202, $this->controller(true)->serialise()->getStatus());
	}

	public function testALoadNeedsAFile(): void {
		$this->request->method('getUploadedFile')->willReturn(null);

		$this->assertSame(400, $this->controller(true)->load()->getStatus());
	}

	public function testAnUploadedSetIsQueuedForLoading(): void {
		$this->request->method('getUploadedFile')->with('file')->willReturn(['tmp_name' => '/tmp/php123']);
		$this->jobs->expects($this->once())->method('queueLoad')->with('beheer', '/tmp/php123')->willReturn(['id' => 2]);

		$this->assertSame(202, $this->controller(true)->load()->getStatus());
	}

	public function testACompletedSetIsDownloaded(): void {
		$path = tempnam(sys_get_temp_dir(), 'set');
		file_put_contents($path, '{"format":"openregister-instance-set"}');
		$this->jobs->method('setFileOf')->with(4)->willReturn($path);

		$response = $this->controller(true)->download(4);
		unlink($path);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('{"format":"openregister-instance-set"}', $response->render());
	}

	public function testAnUnfinishedSetIsAConflict(): void {
		$this->jobs->method('setFileOf')->willThrowException(new \InvalidArgumentException('not yet'));

		$this->assertSame(409, $this->controller(true)->download(4)->getStatus());
	}

	public function testARefusedSerialisationIsABadRequestWithTheReason(): void {
		$this->jobs->method('queueSerialise')->willThrowException(new \InvalidArgumentException('passphrase too short'));

		$response = $this->controller(true)->serialise();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'passphrase too short'], $response->getData());
	}

	public function testARefusedLoadIsABadRequestWithTheReason(): void {
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/php123']);
		$this->jobs->method('queueLoad')->willThrowException(new \InvalidArgumentException('not a set'));

		$response = $this->controller(true)->load();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'not a set'], $response->getData());
	}

	public function testAnUploadWithAnEmptyTemporaryNameIsABadRequest(): void {
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '']);
		$this->jobs->expects($this->never())->method('queueLoad');

		$this->assertSame(400, $this->controller(true)->load()->getStatus());
	}

	public function testAnEncryptionBlockSentAsJsonTextReachesTheJobsDecoded(): void {
		$this->request->method('getParam')->with('encryption')->willReturn('{"passphrase":"lang genoeg"}');
		$this->jobs->expects($this->once())->method('queueSerialise')
			->with('beheer', ['passphrase' => 'lang genoeg'])->willReturn(['id' => 1]);

		$this->assertSame(202, $this->controller(true)->serialise()->getStatus());
	}

	public function testAnEncryptionBlockSentAsAnArrayReachesTheJobsAsItCame(): void {
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/php123']);
		$this->request->method('getParam')->with('encryption')->willReturn(['passphrase' => 'lang genoeg']);
		$this->jobs->expects($this->once())->method('queueLoad')
			->with('beheer', '/tmp/php123', ['passphrase' => 'lang genoeg'])->willReturn(['id' => 2]);

		$this->assertSame(202, $this->controller(true)->load()->getStatus());
	}

	public function testAnEncryptedSetDownloadsAsOpaqueBytesUnderItsOwnExtension(): void {
		$path = tempnam(sys_get_temp_dir(), 'set').'.'.InstanceSetJobs::ENCRYPTED_EXTENSION;
		file_put_contents($path, "\x00sealed");
		$this->jobs->method('setFileOf')->with(5)->willReturn($path);

		$response = $this->controller(true)->download(5);
		unlink($path);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame("\x00sealed", $response->render());
		$this->assertSame('application/octet-stream', $response->getHeaders()['Content-Type']);
		$this->assertStringContainsString('instance-set-5.'.InstanceSetJobs::ENCRYPTED_EXTENSION, $response->getHeaders()['Content-Disposition']);
	}

	public function testAPlainSetDownloadsAsJsonNamedAfterTheJob(): void {
		$path = tempnam(sys_get_temp_dir(), 'set');
		file_put_contents($path, '{}');
		$this->jobs->method('setFileOf')->willReturn($path);

		$response = $this->controller(true)->download(6);
		unlink($path);

		$this->assertSame('application/json', $response->getHeaders()['Content-Type']);
		$this->assertStringContainsString('instance-set-6.json', $response->getHeaders()['Content-Disposition']);
	}

	public function testTheRunnerRunsTheJobAsTheAdministratorWhoStartedIt(): void {
		$job = ['id' => 9, 'startedBy' => 'beheer'];
		$this->jobs->method('runnable')->with(9)->willReturn($job);
		$user = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('beheer')->willReturn($user);
		$session = $this->createMock(IUserSession::class);
		$set = [];
		$session->expects($this->exactly(2))->method('setUser')->willReturnCallback(
			static function (?IUser $who) use (&$set): void {
				$set[] = $who;
			}
		);
		$this->jobs->expects($this->once())->method('run')->with($job)->willReturn($job);

		$this->runJob($users, $session, ['job_id' => 9]);

		$this->assertSame([$user, null], $set);
	}

	public function testAJobWhoseAdministratorIsGoneFails(): void {
		$this->jobs->method('runnable')->willReturn(['id' => 9, 'startedBy' => 'weg']);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$this->jobs->expects($this->once())->method('fail')->with(9, $this->stringContains('no longer exists'));
		$this->jobs->expects($this->never())->method('run');

		$this->runJob($users, $this->createMock(IUserSession::class), ['job_id' => 9]);
	}

	private function runJob(IUserManager $users, IUserSession $session, array $argument): void {
		$runner = new InstanceSetRunner(
			runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(
				time: $this->createMock(ITimeFactory::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			run: new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun(
				jobs: $this->jobs,
				actor: new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetActor(
					userManager: $users,
					userSession: $session
				)
			)
		);
		(new ReflectionMethod(InstanceSetRunner::class, 'run'))->invoke($runner, $argument);
	}
}
