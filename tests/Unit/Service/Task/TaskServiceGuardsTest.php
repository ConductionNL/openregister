<?php

/**
 * TaskService guards: offering without a task, and an unauthorised audit entry in the stand-in check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskValidationException::class)]
final class TaskServiceGuardsTest extends TestCase {

	/**
	 * A service built without collaborators.
	 *
	 * @return TaskService
	 */
	private function service(): TaskService {
		return (new \ReflectionClass(TaskService::class))->newInstanceWithoutConstructor();
	}//end service()

	/**
	 * An audit entry.
	 *
	 * @param string $action     The action
	 * @param string $actor      The actor
	 * @param bool   $authorized Whether it was authorised
	 *
	 * @return TaskAudit
	 */
	private static function entry(string $action, string $actor, bool $authorized): TaskAudit {
		$entry = new TaskAudit();
		$entry->setAction($action);
		$entry->setActor($actor);
		$entry->setAuthorized($authorized);
		return $entry;
	}//end entry()

	/**
	 * Offering with neither a reference nor a uuid is refused.
	 *
	 * @return void
	 */
	public function testOfferingWithoutATaskIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage('offer() needs a task uuid or a TaskActorRef.');
		$this->service()->offer();
	}//end testOfferingWithoutATaskIsRefused()

	/**
	 * A refused move by the stand-in does not count as acting on the task.
	 *
	 * @return void
	 */
	public function testAnUnauthorisedEntryDoesNotCountAsActing(): void {
		$actor   = TaskSubstitution::ACTOR_PREFIX . 'abs-1';
		$entries = [
			self::entry(TaskSubstitution::ACTION_SUBSTITUTE, $actor, true),
			self::entry('complete', 'bob', false),
		];

		$untouched = (new \ReflectionMethod(TaskService::class, 'untouchedSince'))->invoke($this->service(), $entries, $actor, 'bob');

		$this->assertTrue($untouched);
	}//end testAnUnauthorisedEntryDoesNotCountAsActing()
}//end class
