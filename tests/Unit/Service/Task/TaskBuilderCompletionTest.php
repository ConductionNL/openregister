<?php

/**
 * TaskBuilder::applyCompletion(): a closed task imported on the trusted path
 * keeps the moment and identity it was completed with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\MandateEvidenceInterface;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The completion carry-over of a migrated task (#3575).
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskPriority::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
class TaskBuilderCompletionTest extends TestCase {

	/**
	 * A builder whose mandate catalogue is never asked.
	 *
	 * @return TaskBuilder The builder.
	 */
	private function builder(): TaskBuilder {
		return new TaskBuilder(catalogue: $this->createMock(MandateEvidenceInterface::class));
	}//end builder()

	/**
	 * fromData() alone never reads a completion: the HTTP create path cannot assert one.
	 *
	 * @return void
	 */
	public function testFromDataIgnoresACompletion(): void {
		$task = $this->builder()->fromData(
			data: ['title' => 'Approve', 'state' => 'completed', 'completedAt' => '2026-03-02T10:00:00+00:00', 'completedBy' => 'bob'],
			actor: 'anna'
		);

		$this->assertNull($task->getCompletedAt());
		$this->assertNull($task->getCompletedBy());
	}//end testFromDataIgnoresACompletion()

	/**
	 * A closed task keeps the date and identity it was completed with.
	 *
	 * @return void
	 */
	public function testAClosedTaskKeepsItsCompletion(): void {
		$data    = ['title' => 'Approve', 'state' => 'completed', 'completedAt' => '2026-03-02T10:00:00+00:00', 'completedBy' => ' bob '];
		$builder = $this->builder();
		$task    = $builder->fromData(data: $data, actor: 'anna');
		$builder->applyCompletion(task: $task, data: $data);

		$this->assertSame('2026-03-02T10:00:00+00:00', $task->getCompletedAt()?->format(DATE_ATOM));
		$this->assertSame('bob', $task->getCompletedBy());
	}//end testAClosedTaskKeepsItsCompletion()

	/**
	 * Without a completion nothing changes, open or closed.
	 *
	 * @return void
	 */
	public function testNoCompletionLeavesTheTaskAlone(): void {
		$builder = $this->builder();
		$task    = $builder->fromData(data: ['title' => 'Review'], actor: 'anna');
		$builder->applyCompletion(task: $task, data: ['title' => 'Review']);

		$this->assertNull($task->getCompletedAt());
		$this->assertNull($task->getCompletedBy());
	}//end testNoCompletionLeavesTheTaskAlone()

	/**
	 * A completion on an open task is refused by name, not dropped.
	 *
	 * @return void
	 */
	public function testACompletionOnAnOpenTaskIsRefused(): void {
		$data    = ['title' => 'Review', 'completedAt' => '2026-03-02T10:00:00+00:00'];
		$builder = $this->builder();
		$task    = $builder->fromData(data: $data, actor: 'anna');

		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("needs a closed task");

		$builder->applyCompletion(task: $task, data: $data);
	}//end testACompletionOnAnOpenTaskIsRefused()

	/**
	 * An unparsable completion date is refused, naming the field.
	 *
	 * @return void
	 */
	public function testAnUnparsableCompletionDateIsRefused(): void {
		$data    = ['title' => 'Approve', 'state' => 'completed', 'completedAt' => 'last tuesday-ish!!'];
		$builder = $this->builder();
		$task    = $builder->fromData(data: $data, actor: 'anna');

		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("Field 'completedAt' does not parse as a date.");

		$builder->applyCompletion(task: $task, data: $data);
	}//end testAnUnparsableCompletionDateIsRefused()
}//end class
