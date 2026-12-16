<?php

/**
 * Unit tests for the object link a task's VTODO carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-task-projections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskVtodoRenderer;
use OCP\IURLGenerator;
use OCA\OpenRegister\Service\Task\TaskVtodoStatusMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A task without a complete subject (object, register and schema) renders no object link.
 */
#[CoversClass(TaskVtodoRenderer::class)]
#[UsesClass(TaskVtodoStatusMapping::class)]
#[UsesClass(Task::class)]
final class TaskVtodoRendererObjectLinkTest extends TestCase {

	/**
	 * Render a task through a renderer over mocked inbox and URLs.
	 *
	 * @param Task $task The task.
	 *
	 * @return string The VCALENDAR.
	 */
	private function render(Task $task): string {
		$inbox = $this->createMock(TaskInboxService::class);
		$inbox->method('displayTitle')->willReturn('Beoordelen');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://cloud.example/task');

		return (new TaskVtodoRenderer($inbox, $urls))->render($task);
	}//end render()

	public function testATaskWithoutASchemaRendersNoObjectLink(): void {
		$task = new Task();
		$task->setUuid('task-1');
		$task->setState(Task::STATE_ACTIVE);
		$task->setObjectUuid('obj-1');
		$task->setRegisterId(3);

		$vcalendar = $this->render($task);

		$this->assertStringContainsString('UID:task-1', $vcalendar);
		$this->assertStringNotContainsString('X-OPENREGISTER-OBJECT', $vcalendar);
		$this->assertStringNotContainsString('LINK', $vcalendar);
	}//end testATaskWithoutASchemaRendersNoObjectLink()

	public function testATaskWithItsSubjectRendersTheObjectLink(): void {
		$task = new Task();
		$task->setUuid('task-2');
		$task->setState(Task::STATE_ACTIVE);
		$task->setObjectUuid('obj-1');
		$task->setRegisterId(3);
		$task->setSchemaId(7);

		$this->assertStringContainsString('X-OPENREGISTER-OBJECT:obj-1', $this->render($task));
	}//end testATaskWithItsSubjectRendersTheObjectLink()
}//end class
