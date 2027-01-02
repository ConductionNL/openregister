<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\TaskService;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The due order of the session user's tasks: instants, not strings; undated last, by priority.
 */
#[CoversClass(\OCA\OpenRegister\Service\TaskService::class)]
#[UsesClass(\OCA\OpenRegister\Service\TaskVtodoDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskListDirectory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTargetResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class)]
class TaskServiceDueOrderTest extends TestCase {

	/**
	 * Sorts tasks through the private sortedByDue().
	 *
	 * @param list<array> $tasks The tasks.
	 *
	 * @return list<string> The uids in sorted order.
	 */
	private function order(array $tasks): array {
		$service = new TaskService(
			$this->createMock(CalDavBackend::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
			new \OCA\OpenRegister\Service\Task\TaskServiceCollaborators($this->createMock(IURLGenerator::class))
		);
		$method = new ReflectionMethod(TaskService::class, 'sortedByDue');

		return array_column($method->invoke($service, $tasks), 'uid');
	}

	/**
	 * Due values with different offsets compare as moments in time.
	 *
	 * @return void
	 */
	public function testOffsetsCompareAsInstants(): void {
		$tasks = [
			['uid' => 'amsterdam-13h', 'due' => '2026-12-21T13:00:00+01:00', 'priority' => 0],
			['uid' => 'utc-12h30', 'due' => '2026-12-21T12:30:00+00:00', 'priority' => 0],
			['uid' => 'past-due', 'due' => '2026-12-01T09:00:00+00:00', 'priority' => 0],
		];

		self::assertSame(['past-due', 'amsterdam-13h', 'utc-12h30'], $this->order(tasks: $tasks));
	}

	/**
	 * Undated tasks come after every dated one, highest priority first, then in read order.
	 *
	 * @return void
	 */
	public function testUndatedLastByPriority(): void {
		$tasks = [
			['uid' => 'undated-none', 'due' => null, 'priority' => 0],
			['uid' => 'undated-low', 'due' => null, 'priority' => 9],
			['uid' => 'next-week', 'due' => '2026-12-28T09:00:00+01:00', 'priority' => 0],
			['uid' => 'undated-high', 'due' => null, 'priority' => 1],
			['uid' => 'undated-none-2', 'due' => '', 'priority' => 0],
			['uid' => 'unreadable', 'due' => 'not a date', 'priority' => 0],
			['uid' => 'tomorrow', 'due' => '2026-12-21T13:00:00+01:00', 'priority' => 5],
		];

		self::assertSame(
			['tomorrow', 'next-week', 'undated-high', 'undated-low', 'undated-none', 'undated-none-2', 'unreadable'],
			$this->order(tasks: $tasks)
		);
	}
}
