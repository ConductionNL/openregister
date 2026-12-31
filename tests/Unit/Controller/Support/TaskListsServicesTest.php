<?php

/**
 * Unit tests for TaskListsServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskListsServices;
use OCA\OpenRegister\Controller\Support\TaskListsSession;
use OCA\OpenRegister\Controller\Support\TaskListsStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\TaskListsServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TaskListsSession::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TaskListsStore::class)]
class TaskListsServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$tasks = $this->double(ObjectCalendarTasksInterface::class);
		$locator = $this->double(VtodoCalendarLocator::class);
		$userSession = $this->double(IUserSession::class);
		$l10n = $this->double(IL10N::class);

		$services = new TaskListsServices(
			store: new TaskListsStore(
				tasks: $tasks,
				locator: $locator
			),
			session: new TaskListsSession(
				userSession: $userSession,
				l10n: $l10n
			)
		);

		$this->assertSame($tasks, $services->tasks);
		$this->assertSame($locator, $services->locator);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($l10n, $services->l10n);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$tasks = $this->double(ObjectCalendarTasksInterface::class);

		$services = new TaskListsServices(
			store: new TaskListsStore(
				tasks: $tasks
			),
			session: new TaskListsSession()
		);

		$this->assertNull($services->locator);
		$this->assertNull($services->userSession);
		$this->assertNull($services->l10n);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
