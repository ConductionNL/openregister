<?php

/**
 * The inbox query the user-wide task aggregate builds from the request and the caller.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxQuery;
use OCA\OpenRegister\Controller\Support\TasksControllerServices;
use OCA\OpenRegister\Controller\Support\TasksDomain;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The criteria carry the asked states and scope, the sort with its direction, and the caller's groups.
 *
 * @covers \OCA\OpenRegister\Controller\Support\TaskInboxQuery
 * @uses \OCA\OpenRegister\Controller\Support\TaskInboxCaller
 * @uses \OCA\OpenRegister\Controller\Support\TasksControllerServices
 * @uses \OCA\OpenRegister\Controller\Support\TasksDomain
 * @uses \OCA\OpenRegister\Controller\Support\TasksPlatform
 * @uses \OCA\OpenRegister\Db\TaskInboxAudience
 * @uses \OCA\OpenRegister\Db\TaskInboxCriteria
 * @uses \OCA\OpenRegister\Db\TaskInboxDueWindow
 * @uses \OCA\OpenRegister\Db\TaskInboxFilter
 * @uses \OCA\OpenRegister\Db\TaskInboxOrder
 * @uses \OCA\OpenRegister\Db\TaskInboxSelection
 * @uses \OCA\OpenRegister\Db\TaskInboxAnchor
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\Task\TaskTemporalProjection
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */
final class TaskInboxQueryTest extends TestCase {

	/**
	 * The query over a request carrying these parameters and a caller in two groups.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param bool                 $admin  Whether the group manager affirms admin.
	 *
	 * @return TaskInboxQuery The query.
	 */
	private function query(array $params, bool $admin = false): TaskInboxQuery {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => ($params[$name] ?? $default));

		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['finance', 'ops']);
		$groups->method('isAdmin')->willReturn($admin);

		$services = new TasksControllerServices(
			domain: new TasksDomain(taskService: $this->createMock(ObjectCalendarTasksInterface::class), objectService: $this->createMock(ObjectOperationsInterface::class)),
			platform: new TasksPlatform(userSession: $session, groupManager: $groups)
		);

		return new TaskInboxQuery(request: $request, services: $services);
	}//end query()

	/**
	 * The asked states and scope reach the criteria, the caller's groups join the audience.
	 *
	 * @return void
	 */
	public function testTheAskedStatesScopeAndGroupsReachTheCriteria(): void {
		$criteria = $this->query(['isTerminal' => 'false'], admin: true)->criteria(uid: 'alice', asked: ['limit' => 50, 'offset' => 0, 'scope' => 'pooled', 'states' => ['active']]);

		$this->assertSame(['active'], $criteria->states);
		$this->assertFalse($criteria->isTerminal);
		$this->assertSame('alice', $criteria->uid);
		$this->assertSame('pooled', $criteria->scope);
		$this->assertSame(['finance', 'ops'], $criteria->groupIds);
		$this->assertTrue($criteria->isAdmin);
		$this->assertNull($criteria->overdueAt);
	}//end testTheAskedStatesScopeAndGroupsReachTheCriteria()

	/**
	 * A leading minus on the sort key means descending, and overdue asks for a cutoff.
	 *
	 * @return void
	 */
	public function testTheSortDirectionAndTheOverdueCutoffAreRead(): void {
		$criteria = $this->query(['sort' => '-priority', 'overdue' => 'true'])->criteria(uid: 'alice', asked: ['limit' => 50, 'offset' => 0, 'scope' => TaskInboxCriteria::SCOPE_ALL, 'states' => []]);

		$this->assertSame('priority', $criteria->sort);
		$this->assertTrue($criteria->sortDescending);
		$this->assertNotNull($criteria->overdueAt);
		$this->assertNull($criteria->isTerminal);
		$this->assertFalse($criteria->isAdmin);
	}//end testTheSortDirectionAndTheOverdueCutoffAreRead()
}//end class
