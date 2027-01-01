<?php

/**
 * A record's task list carries each task's form, as the single read does.
 *
 * The tasks widget on a record works the first open task in place and reads
 * its form off the LIST row. The single read already merged the form
 * resolver's description; the list did not, so a case's Tasks tab showed a
 * task with a declared form as a task without one. These tests pin the list
 * half: with a resolver, every row carries the resolver's surface for ITS
 * task; without one, nothing is added; and a failing description never
 * costs the row its other fields.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\Task\TaskFormResolverInterface;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The form surface on inbox rows.
 *
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskInboxService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\InboxListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxPage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxRowFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
class TaskInboxFormsTest extends TestCase {

	/**
	 * The datastore, mocked.
	 *
	 * @var TaskMapper&MockObject
	 */
	private TaskMapper&MockObject $tasks;

	/**
	 * The service under test.
	 *
	 * @var TaskInboxService
	 */
	private TaskInboxService $inbox;

	/**
	 * Build the service over two tasks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks = $this->createMock(TaskMapper::class);
		$this->tasks->method('findInbox')->willReturn([$this->task(uuid: 't-form'), $this->task(uuid: 't-plain')]);
		$this->tasks->method('countInbox')->willReturn(2);
		$this->inbox = new TaskInboxService(tasks: $this->tasks, logger: new NullLogger());
	}//end setUp()

	/**
	 * One open task.
	 *
	 * @param string $uuid Its uuid.
	 *
	 * @return Task The task.
	 */
	private function task(string $uuid): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setTitle('Task ' . $uuid);
		$task->setState(Task::STATE_ENABLED);
		$task->setPerformerType(Task::PERFORMER_USER);

		return $task;
	}//end task()

	/**
	 * The criteria of a record's task list.
	 *
	 * @return TaskInboxCriteria The criteria.
	 */
	private function criteria(): TaskInboxCriteria {
		return new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice'));
	}//end criteria()

	/**
	 * Each row carries the surface the resolver describes for THAT row's
	 * task: a declared form on one, none on the other, never swapped.
	 *
	 * @return void
	 */
	public function testEachRowCarriesTheFormItsOwnTaskPresents(): void {
		$declared = ['kind' => 'fields', 'state' => 'ready', 'fields' => [['field' => 'description', 'required' => true, 'order' => 0]]];
		$forms = $this->createMock(TaskFormResolverInterface::class);
		$forms->expects($this->exactly(2))->method('describe')->willReturnCallback(
			static function (TaskInterface $task) use ($declared): array {
				if ($task->getUuid() === 't-form') {
					return ['form' => $declared, 'requireChecklist' => true, 'behaviours' => ['expiresAt' => null]];
				}

				return ['form' => null, 'requireChecklist' => false, 'behaviours' => ['expiresAt' => null]];
			}
		);

		$page = $this->inbox->inboxWithForms(criteria: $this->criteria(), page: new TaskInboxPage(limit: 25, offset: 0), forms: $forms);

		self::assertSame(2, $page['total']);
		self::assertSame('t-form', $page['results'][0]['uuid']);
		self::assertSame($declared, $page['results'][0]['form']);
		self::assertTrue($page['results'][0]['requireChecklist']);
		self::assertSame('t-plain', $page['results'][1]['uuid']);
		self::assertNull($page['results'][1]['form']);
		self::assertFalse($page['results'][1]['requireChecklist']);
		// The row's own fields stay beside the surface.
		self::assertSame('Task t-form', $page['results'][0]['displayTitle']);
	}//end testEachRowCarriesTheFormItsOwnTaskPresents()

	/**
	 * The plain inbox adds no form: its rows open the task, whose read
	 * carries it, and the key's absence is what a reader of the list sees.
	 *
	 * @return void
	 */
	public function testThePlainInboxCarriesNoForm(): void {
		$page = $this->inbox->inbox(criteria: $this->criteria(), page: new TaskInboxPage(limit: 25, offset: 0));

		self::assertCount(2, $page['results']);
		self::assertArrayNotHasKey('form', $page['results'][0]);
		self::assertArrayNotHasKey('requireChecklist', $page['results'][1]);
	}//end testThePlainInboxCarriesNoForm()

	/**
	 * A description that throws costs the row its form, not the row: the
	 * list still answers every task with its other fields.
	 *
	 * @return void
	 */
	public function testAFailingDescriptionKeepsTheRowWithoutAForm(): void {
		$forms = $this->createMock(TaskFormResolverInterface::class);
		$forms->method('describe')->willReturnCallback(
			static function (TaskInterface $task): array {
				if ($task->getUuid() === 't-form') {
					throw new RuntimeException('graph unreadable');
				}

				return ['form' => null, 'requireChecklist' => false, 'behaviours' => []];
			}
		);

		$page = $this->inbox->inboxWithForms(criteria: $this->criteria(), page: null, forms: $forms);

		self::assertCount(2, $page['results']);
		self::assertArrayNotHasKey('form', $page['results'][0]);
		self::assertSame('Task t-form', $page['results'][0]['displayTitle']);
		self::assertArrayHasKey('form', $page['results'][1]);
	}//end testAFailingDescriptionKeepsTheRowWithoutAForm()
}//end class
