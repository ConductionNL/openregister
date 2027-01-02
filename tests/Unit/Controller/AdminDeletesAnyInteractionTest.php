<?php

/**
 * AdminDeletesAnyInteractionTest: an administrator deletes another user's task and file on an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\FilesController;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\TaskService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FilesControllerFactory;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TasksControllerFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Neither delete route looks at who created the task or the file: what decides is the object the
 * interaction hangs on. These tests delete a task and a file that another user created, as the
 * administrator the session would hold, and expect success.
 */
final class AdminDeletesAnyInteractionTest extends TestCase {

	/**
	 * The mocked HTTP request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The mocked object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The object the interactions hang on.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $object;

	/**
	 * Build the object and the object service that resolves it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request       = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$this->object = new ObjectEntity();
		$this->object->setUuid('obj-1');
		$this->object->setRegister('5');
		$this->object->setSchema('9');
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn($this->object);
	}//end setUp()

	/**
	 * An administrator deletes a task that another user created on the object.
	 *
	 * @return void
	 */
	public function testAdministratorDeletesATaskAnotherUserCreated(): void {
		$taskService = $this->createMock(TaskService::class);
		$taskService->method('getTasksForObject')->willReturn(
			[['id' => 'task-9', 'calendarId' => 'cal-7', 'creator' => 'someone-else']]
		);
		$taskService->expects($this->once())->method('deleteTask')->with('cal-7', 'task-9');

		$controller = TasksControllerFactory::create('openregister', $this->request, $taskService, $this->objectService);
		$result     = $controller->destroy('reg', 'sch', 'obj-1', 'task-9');

		$this->assertSame(200, $result->getStatus());
		$this->assertTrue($result->getData()['success']);
	}//end testAdministratorDeletesATaskAnotherUserCreated()

	/**
	 * An administrator deletes a file that another user uploaded to the object.
	 *
	 * @return void
	 */
	public function testAdministratorDeletesAFileAnotherUserUploaded(): void {
		$fileService = $this->createMock(FileService::class);
		$fileService->expects($this->once())->method('deleteFile')->with(41, $this->object)->willReturn(true);

		$controller = $this->filesController(fileService: $fileService);
		$result     = $controller->delete('reg', 'sch', 'obj-1', 41);

		$this->assertSame(200, $result->getStatus());
		$this->assertTrue($result->getData()['success']);
	}//end testAdministratorDeletesAFileAnotherUserUploaded()

	/**
	 * A task that is not on the object is still refused for an administrator.
	 *
	 * @return void
	 */
	public function testATaskThatIsNotOnTheObjectIsNotDeleted(): void {
		$taskService = $this->createMock(TaskService::class);
		$taskService->method('getTasksForObject')->willReturn([]);
		$taskService->expects($this->never())->method('deleteTask');

		$controller = TasksControllerFactory::create('openregister', $this->request, $taskService, $this->objectService);

		$this->assertSame(404, $controller->destroy('reg', 'sch', 'obj-1', 'task-9')->getStatus());
	}//end testATaskThatIsNotOnTheObjectIsNotDeleted()

	/**
	 * The files controller around the given file service.
	 *
	 * @param FileService $fileService The file service.
	 *
	 * @return FilesController The controller.
	 */
	private function filesController(FileService $fileService): FilesController {
		return FilesControllerFactory::create(
			$this->request,
			$fileService,
			$this->objectService,
			$this->createMock(IRootFolder::class),
			$this->createMock(IUserManager::class),
			$this->createMock(IEventDispatcher::class)
		);
	}//end filesController()
}//end class
