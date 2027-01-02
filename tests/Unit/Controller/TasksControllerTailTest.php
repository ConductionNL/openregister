<?php

/**
 * Tail test for TasksController::allUserTasks(): a session gone at the group read is in no group.
 *
 * The caller's uid is read from the session first; when the session is gone by
 * the time their groups are read, the inbox is asked with no groups, so pooled
 * tasks of a group cannot reach a caller who is no longer signed in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\TasksController;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TasksControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(TasksController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxPage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxAnswers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxQuery::class)]
final class TasksControllerTailTest extends TestCase {

	public function testASessionGoneAtTheGroupReadAsksTheInboxWithNoGroups(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');

		$inbox = $this->createMock(TaskInboxService::class);
		$inbox->expects($this->once())->method('inbox')
			->with($this->callback(static fn (TaskInboxCriteria $criteria): bool => $criteria->uid === 'behandelaar' && $criteria->groupIds === []))
			->willReturn(['results' => [], 'total' => 0]);

		$controller = TasksControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(ObjectCalendarTasksInterface::class),
			$this->createMock(ObjectService::class),
			$inbox,
			$session,
			null,
			$groups
		);

		$response = $controller->allUserTasks();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}
}
