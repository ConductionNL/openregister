<?php

/**
 * importPreview#confirmBase: only an administrator queues a whole-base import.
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

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ImportPreviewRunner;
use OCA\OpenRegister\Controller\ImportPreviewController;
use OCA\OpenRegister\Db\ImportPreviewFinderInterface;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCA\OpenRegister\Service\Import\ImportPreviewService;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Service\Import\SourceRowReader;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ImportPreviewControllerFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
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
 * The confirmation half of REQ-IPC-006.
 */
final class ImportPreviewConfirmBaseTest extends TestCase {

	/** @var BaseImportRun&MockObject */
	private BaseImportRun $baseRun;

	protected function setUp(): void {
		$this->baseRun = $this->createMock(BaseImportRun::class);
	}

	private function controller(?string $uid, bool $admin, ?array $upload, array $params=[]): ImportPreviewController {
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn($upload);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default=null) => ($params[$key] ?? $default));

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return ImportPreviewControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(ImportPreviewService::class),
			$this->createMock(ImportPreviewMapper::class),
			$this->createMock(ImportPreviewRowMapper::class),
			new SourceRowReader(),
			$this->createMock(RegisterMapper::class),
			$this->createMock(IJobList::class),
			$session,
			$groups,
			baseRun: $this->baseRun
		);
	}

	public function testOnlyASignedInAdministratorMayConfirm(): void {
		$this->baseRun->expects($this->never())->method('queue');

		$this->assertSame(401, $this->controller(null, false, ['tmp_name' => '/tmp/x'])->confirmBase()->getStatus());
		$this->assertSame(403, $this->controller('medewerker', false, ['tmp_name' => '/tmp/x'])->confirmBase()->getStatus());
		$this->assertSame(400, $this->controller('beheer', true, null)->confirmBase()->getStatus());
	}

	public function testTheConfirmedProposalIsQueuedWithTheAdministratorsChanges(): void {
		$changes = ['register' => ['title' => 'Projecten 2026']];
		$this->baseRun->expects($this->once())->method('queue')
			->with(
				$this->equalTo(new BaseImportUpload(uid: 'beheer', format: 'airtable', filePath: '/tmp/php1')),
				$this->equalTo(new BaseImportOptions(overrides: $changes, policy: 'create-only', trial: false, views: false))
			)
			->willReturn(['id' => 4, 'state' => 'running']);

		$response = $this->controller(
			'beheer',
			true,
			['tmp_name' => '/tmp/php1'],
			['format' => 'airtable', 'proposal' => json_encode($changes), 'policy' => 'create-only']
		)->confirmBase();

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['id' => 4, 'state' => 'running'], $response->getData());
	}

	public function testATrialWithViewsIsQueuedWithBothChoicesAndTheDefaultFormat(): void {
		$this->baseRun->expects($this->once())->method('queue')
			->with(
				$this->equalTo(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: '/tmp/php2')),
				$this->equalTo(new BaseImportOptions(overrides: [], policy: null, trial: true, views: true))
			)
			->willReturn(['id' => 5, 'state' => 'running']);

		$response = $this->controller('beheer', true, ['tmp_name' => '/tmp/php2'], ['trial' => 'true', 'views' => '1'])->confirmBase();

		$this->assertSame(202, $response->getStatus());
	}

	public function testChangesAlreadyDecodedAreQueuedAsIs(): void {
		$changes = ['schemas' => ['taken' => ['title' => 'Taken']]];
		$this->baseRun->expects($this->once())->method('queue')
			->with(
				$this->equalTo(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: '/tmp/php3')),
				$this->equalTo(new BaseImportOptions(overrides: $changes, policy: null, trial: false, views: false))
			)
			->willReturn(['id' => 6]);

		$response = $this->controller('beheer', true, ['tmp_name' => '/tmp/php3'], ['proposal' => $changes])->confirmBase();

		$this->assertSame(202, $response->getStatus());
	}

	public function testAnUploadWithoutATemporaryPathIsNoFile(): void {
		$this->baseRun->expects($this->never())->method('queue');

		$response = $this->controller('beheer', true, ['tmp_name' => ''])->confirmBase();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('No file uploaded', $response->getData()['error']);
	}

	public function testUnreadableChangesOrAnUnreadableBaseAre400(): void {
		$this->assertSame(400, $this->controller('beheer', true, ['tmp_name' => '/tmp/x'], ['proposal' => '{nope'])->confirmBase()->getStatus());

		$this->baseRun->method('queue')->willThrowException(new InvalidArgumentException('readable formats: baserow'));
		$response = $this->controller('beheer', true, ['tmp_name' => '/tmp/x'], ['format' => 'grist'])->confirmBase();
		$this->assertSame(400, $response->getStatus());
		$this->assertSame('readable formats: baserow', $response->getData()['error']);
	}

	public function testTheRunnerWritesTheBaseAsTheAdministratorWhoConfirmedIt(): void {
		$job = ['id' => 4, 'startedBy' => 'beheer'];
		$user = $this->createMock(IUser::class);
		$this->baseRun->method('runnable')->with(4)->willReturn($job);
		$this->baseRun->expects($this->once())->method('run')->with($job, $user)->willReturn($job);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('beheer')->willReturn($user);
		$set = [];
		$session = $this->createMock(IUserSession::class);
		$session->method('setUser')->willReturnCallback(
			static function (?IUser $who) use (&$set): void {
				$set[] = $who;
			}
		);
		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->expects($this->never())->method('runPreview');
		$finder = $this->createMock(ImportPreviewFinderInterface::class);
		$finder->expects($this->never())->method('find');

		$runner = new ImportPreviewRunner(
			$this->createMock(ITimeFactory::class),
			new \OCA\OpenRegister\BackgroundJob\Support\ImportPreviewJobServices($finder, $service, $this->createMock(LoggerInterface::class)),
			new \OCA\OpenRegister\BackgroundJob\Support\BaseImportJobServices($this->baseRun, $users, $session)
		);
		(new ReflectionMethod(ImportPreviewRunner::class, 'run'))->invoke($runner, ['phase' => ImportPreviewRunner::PHASE_BASE, 'job_id' => 4]);

		$this->assertSame([$user, null], $set);
	}
}
