<?php

/**
 * Tail tests for ScheduledReportsController: a session that has no user by the admin check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportsInterface;
use OCA\OpenRegister\Notifications\Controller\ScheduledReportsController;
use OCA\OpenRegister\Notifications\Controller\Support\ScheduledReportsControllerServices;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a user at the admin check, the caller is not an admin.
 */
#[CoversClass(ScheduledReportsController::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(ScheduledReportsControllerServices::class)]
final class ScheduledReportsControllerTailTest extends TestCase {

	/**
	 * `?all=true` from a session whose user is gone by the admin check lists only the caller's own reports.
	 *
	 * @return void
	 */
	public function testAllWithoutAUserAtTheAdminCheckListsOwnReports(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('true');
		$service = $this->createMock(ScheduledReportsInterface::class);
		$service->expects($this->never())->method('findAllForAdmin');
		$service->expects($this->once())->method('findForOwner')->with('alice')->willReturn([]);

		$controller = new ScheduledReportsController(
			$request,
			new ScheduledReportsControllerServices(
				service: $service,
				jobList: $this->createMock(IJobList::class),
				session: new ControllerSession(userSession: $userSession, groupManager: $groups, logger: $this->createMock(LoggerInterface::class))
			)
		);

		$response = $controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}//end testAllWithoutAUserAtTheAdminCheckListsOwnReports()
}//end class
