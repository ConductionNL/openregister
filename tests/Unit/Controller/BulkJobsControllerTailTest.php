<?php

/**
 * Tail tests for BulkJobsController: a session that ends mid-request
 *
 * The controller reads the session twice on its way to a reversal and on its
 * way to a job someone else started: once to load the job and once more for
 * the actor or the administrator check. A session that is gone at the second
 * read answers 401 for a reversal and the plain 404 for a stranger's job.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\BulkJobsController;
use OCA\OpenRegister\Controller\Support\BulkJobCsv;
use OCA\OpenRegister\Controller\Support\BulkJobParams;
use OCA\OpenRegister\Controller\Support\BulkJobsControllerServices;
use OCA\OpenRegister\Controller\Support\BulkJobsDomain;
use OCA\OpenRegister\Controller\Support\BulkJobsPlatform;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversal;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\BulkJobsControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(BulkJobsController::class)]
#[UsesClass(BulkJobCsv::class)]
#[UsesClass(BulkJobParams::class)]
#[UsesClass(BulkJobsControllerServices::class)]
#[UsesClass(BulkJobsDomain::class)]
#[UsesClass(BulkJobsPlatform::class)]
#[UsesClass(BulkJob::class)]
final class BulkJobsControllerTailTest extends TestCase {

	private BulkJobReversal $reversal;

	private BulkJobMapper $jobMapper;

	private IUserSession $userSession;

	private IGroupManager $groupManager;

	protected function setUp(): void {
		parent::setUp();

		$this->reversal = $this->createMock(BulkJobReversal::class);
		$this->jobMapper = $this->createMock(BulkJobMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('coordinator');
		// Signed in for the first read, gone by the second.
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls($user, null);
	}

	private function controller(): BulkJobsController {
		return BulkJobsControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(BulkJobService::class),
			$this->reversal,
			$this->jobMapper,
			$this->createMock(BulkActionRegistry::class),
			$this->userSession,
			$this->groupManager
		);
	}

	private function job(string $owner): BulkJob {
		$job = new BulkJob();
		$job->setId(5);
		$job->setStartedBy($owner);

		return $job;
	}

	public function testAReversalWhoseSessionEndsAfterTheJobLoadsAnswers401(): void {
		$this->jobMapper->method('find')->with(5)->willReturn($this->job('coordinator'));
		$this->reversal->expects($this->never())->method('reverse');

		$response = $this->controller()->reverse(5);

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}

	public function testAStrangersJobIsNotFoundWhenTheSessionIsGoneAtTheAdministratorCheck(): void {
		$this->jobMapper->method('find')->with(5)->willReturn($this->job('someone-else'));
		$this->groupManager->expects($this->never())->method('isAdmin');

		$response = $this->controller()->reverse(5);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'No such bulk job'], $response->getData());
	}
}
