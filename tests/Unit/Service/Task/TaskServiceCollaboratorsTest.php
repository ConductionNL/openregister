<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\Task\TaskServiceCollaborators;
use OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate;
use OCA\OpenRegister\Service\TaskService;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * TaskService takes its URL generator, write-back gate and user directory from one collaborators object.
 */
#[CoversClass(TaskServiceCollaborators::class)]
#[UsesClass(TaskService::class)]
#[UsesClass(\OCA\OpenRegister\Service\TaskVtodoDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskListDirectory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTargetResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class)]
final class TaskServiceCollaboratorsTest extends TestCase {

	/**
	 * Without a gate or a user directory both stay null: the service fails closed on projected updates.
	 *
	 * @return void
	 */
	public function testGateAndUserDirectoryDefaultToNull(): void {
		$urls = $this->createStub(IURLGenerator::class);
		$collaborators = new TaskServiceCollaborators(urlGenerator: $urls);

		self::assertSame($urls, $collaborators->urlGenerator());
		self::assertNull($collaborators->gate());
		self::assertNull($collaborators->userManager());
	}//end testGateAndUserDirectoryDefaultToNull()

	/**
	 * The withers return a copy carrying the collaborator and leave the original as it was.
	 *
	 * @return void
	 */
	public function testWithersReturnACopyAndLeaveTheOriginal(): void {
		$urls = $this->createStub(IURLGenerator::class);
		$users = $this->createStub(IUserManager::class);
		$gate = (new \ReflectionClass(TaskVtodoWriteBackGate::class))->newInstanceWithoutConstructor();
		$bare = new TaskServiceCollaborators(urlGenerator: $urls);

		$full = $bare->withGate(gate: $gate)->withUserManager(userManager: $users);

		self::assertSame($gate, $full->gate());
		self::assertSame($users, $full->userManager());
		self::assertSame($urls, $full->urlGenerator());
		self::assertNull($bare->gate());
		self::assertNull($bare->userManager());
	}//end testWithersReturnACopyAndLeaveTheOriginal()

	/**
	 * The service's deep link to the Tasks app comes from the collaborators' URL generator.
	 *
	 * @return void
	 */
	public function testTheServiceLinksThroughTheCollaboratorsUrlGenerator(): void {
		if (class_exists(CalDavBackend::class) === false) {
			self::markTestSkipped('CalDavBackend is not available');
		}

		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->atLeastOnce())->method('linkToRoute')->with('tasks.page.index')->willReturn('/apps/tasks/');
		$session = $this->createStub(IUserSession::class);
		$service = new TaskService(
			$this->createStub(CalDavBackend::class),
			$session,
			new NullLogger(),
			new TaskServiceCollaborators(urlGenerator: $urls)
		);

		self::assertInstanceOf(TaskService::class, $service);
		$link = (new \ReflectionMethod(TaskService::class, 'tasksAppBase'))->invoke($service);
		self::assertSame('/apps/tasks/', $link);
	}//end testTheServiceLinksThroughTheCollaboratorsUrlGenerator()
}//end class
