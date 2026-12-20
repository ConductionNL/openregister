<?php

/**
 * TasksController::updateUserTask(): the session user's own task, by uid.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-the-session-user-updates-one-of-their-own-tasks-by-uid
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TasksControllerFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The write side of the user-wide task list.
 */
class TasksControllerUserTaskTest extends TestCase {
	/** @var IRequest&MockObject */
	private IRequest $request;

	/** @var ObjectCalendarTasksInterface&MockObject */
	private ObjectCalendarTasksInterface $tasks;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->tasks = $this->createMock(ObjectCalendarTasksInterface::class);
		$this->session = $this->createMock(IUserSession::class);
	}

	private function controller(): \OCA\OpenRegister\Controller\TasksController {
		return TasksControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			taskService: $this->tasks,
			objectService: $this->createMock(ObjectService::class),
			userSession: $this->session,
		);
	}

	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('noor');
		$this->session->method('getUser')->willReturn($user);
	}

	public function testItCompletesTheTaskWithOnlyTheTaskFields(): void {
		$this->signedIn();
		$this->request->method('getParams')->willReturn(['status' => 'completed', 'uid' => 'abc', '_route' => 'x', 'owner' => 'other']);
		$this->tasks->expects($this->once())->method('changeUserTask')
			->with('abc', ['status' => 'completed'])
			->willReturn(['uid' => 'abc', 'status' => 'completed']);

		$response = $this->controller()->updateUserTask('abc');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('completed', $response->getData()['status']);
	}

	public function testWithoutASessionNothingIsWritten(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->tasks->expects($this->never())->method('changeUserTask');

		$this->assertSame(401, $this->controller()->updateUserTask('abc')->getStatus());
	}

	public function testAnUnknownOrForeignUidAnswers404(): void {
		$this->signedIn();
		$this->request->method('getParams')->willReturn(['status' => 'completed']);
		$this->tasks->method('changeUserTask')->willThrowException(new Exception('Task not found', 404));

		$this->assertSame(404, $this->controller()->updateUserTask('someone-elses')->getStatus());
	}

	public function testARefusedProjectedTaskAnswers403(): void {
		$this->signedIn();
		$this->request->method('getParams')->willReturn(['status' => 'completed']);
		$this->tasks->method('changeUserTask')->willThrowException(new TaskAccessDeniedException('Not allowed'));

		$response = $this->controller()->updateUserTask('engine-task');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('Not allowed', $response->getData()['error']);
	}

	public function testAnyOtherFailureAnswers400(): void {
		$this->signedIn();
		$this->request->method('getParams')->willReturn(['due' => 'not a date']);
		$this->tasks->method('changeUserTask')->willThrowException(new Exception('Bad due'));

		$this->assertSame(400, $this->controller()->updateUserTask('abc')->getStatus());
	}
}//end class
