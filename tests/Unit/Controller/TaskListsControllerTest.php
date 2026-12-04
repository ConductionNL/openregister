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

		$result = (new TaskListsController($request, $tasks))->index();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame($lists, $result->getData());
	}

	public function testWithoutASessionItAnswers401(): void {
		$tasks = $this->createMock(ObjectCalendarTasksInterface::class);
		$tasks->method('writableTaskLists')->willThrowException(new Exception('No user logged in'));

		$result = (new TaskListsController($this->createMock(IRequest::class), $tasks))->index();

		$this->assertSame(401, $result->getStatus());
	}
}
