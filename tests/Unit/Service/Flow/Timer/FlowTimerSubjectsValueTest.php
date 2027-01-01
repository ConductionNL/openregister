<?php

/**
 * Unit tests for the FlowTimerSubjects value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerSubjects;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The task stores and dispatcher a timer acts on. Every constructor argument is carried unchanged.
 */
#[CoversClass(FlowTimerSubjects::class)]
final class FlowTimerSubjectsValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$tasks = $this->createMock(TaskMapper::class);
		$taskService = $this->createMock(TaskServiceInterface::class);
		$dispatcher = $this->createMock(IEventDispatcher::class);

		$value = new FlowTimerSubjects(tasks: $tasks, taskService: $taskService, dispatcher: $dispatcher);

		$this->assertSame($tasks, $value->tasks);
		$this->assertSame($taskService, $value->taskService);
		$this->assertSame($dispatcher, $value->dispatcher);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
