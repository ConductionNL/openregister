<?php

/**
 * The task dialog's list picker source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\TaskListsController;
use OCA\OpenRegister\Controller\Support\TaskListsServices;
use OCA\OpenRegister\Controller\Support\TaskListsSession;
use OCA\OpenRegister\Controller\Support\TaskListsStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class TaskListsControllerTest extends TestCase {

	public function testItAnswersTheWritableListsOfTheNamedUser(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['user', null, 'anne']]);
		$lists = [['id' => 7, 'uri' => 'team_shared_by_anne', 'displayName' => 'Team', 'color' => null, 'owner' => 'anne', 'shared' => true]];
		$tasks = $this->createMock(ObjectCalendarTasksInterface::class);
		$tasks->expects($this->once())->method('writableTaskLists')->with('anne')->willReturn($lists);

		$result = (new TaskListsController(
			request: $request,
			services: new TaskListsServices(
				store: new TaskListsStore(
					tasks: $tasks
				),
				session: new TaskListsSession()
			)
		))->index();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame($lists, $result->getData());
	}

	public function testWithoutASessionItAnswers401(): void {
		$tasks = $this->createMock(ObjectCalendarTasksInterface::class);
		$tasks->method('writableTaskLists')->willThrowException(new Exception('No user logged in'));

		$result = (new TaskListsController(
			request: $this->createMock(IRequest::class),
			services: new TaskListsServices(
				store: new TaskListsStore(
					tasks: $tasks
				),
				session: new TaskListsSession()
			)
		))->index();

		$this->assertSame(401, $result->getStatus());
	}

	/**
	 * A user without a task list gets one made with 201; the name defaults to the translated "Tasks" (#977).
	 */
	public function testCreateMakesTheSessionUsersListWith201(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('newbie');
		$session = $this->createMock(\OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturn('Taken');
		$locator = $this->createMock(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class);
		$locator->expects($this->once())->method('ensureForUser')->with('newbie', 'Taken')
			->willReturn(['id' => 9, 'uri' => 'tasks', 'created' => true]);

		$result = (new TaskListsController(
			request: $this->createMock(IRequest::class),
			services: new TaskListsServices(
				store: new TaskListsStore(
					tasks: $this->createMock(ObjectCalendarTasksInterface::class),
					locator: $locator
				),
				session: new TaskListsSession(
					userSession: $session,
					l10n: $l10n
				)
			)
		))->create();

		$this->assertSame(201, $result->getStatus());
		$this->assertSame('tasks', $result->getData()['uri']);
	}

	/**
	 * Without a session user nothing is made.
	 */
	public function testCreateWithoutASessionAnswers401(): void {
		$locator = $this->createMock(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class);
		$locator->expects($this->never())->method('ensureForUser');

		$result = (new TaskListsController(
			request: $this->createMock(IRequest::class),
			services: new TaskListsServices(
				store: new TaskListsStore(
					tasks: $this->createMock(ObjectCalendarTasksInterface::class),
					locator: $locator
				),
				session: new TaskListsSession(
					userSession: $this->createMock(\OCP\IUserSession::class)
				)
			)
		))->create();

		$this->assertSame(401, $result->getStatus());
	}

	public function testAListThatCannotBeMadeAnswers500WithTheReason(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('newbie');
		$session = $this->createMock(\OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['name', null, 'Mijn taken']]);
		$locator = $this->createMock(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class);
		$locator->expects($this->once())->method('ensureForUser')->with('newbie', 'Mijn taken')
			->willThrowException(new Exception('CalDAV backend unavailable'));

		$result = (new TaskListsController(
			request: $request,
			services: new TaskListsServices(
				store: new TaskListsStore(
					tasks: $this->createMock(ObjectCalendarTasksInterface::class),
					locator: $locator
				),
				session: new TaskListsSession(
					userSession: $session
				)
			)
		))->create();

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'CalDAV backend unavailable'], $result->getData());
	}
}
