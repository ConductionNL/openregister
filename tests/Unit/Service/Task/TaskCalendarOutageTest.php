<?php

/**
 * A calendar backend that fails every write does not stop an assignment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-delivery-failure-never-fails-the-task
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskCandidateMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Event\TaskTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Listener\TaskCalendarProjectionListener;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCalendarProjector;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskProjectionService;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use RuntimeException;
use Stringable;

/**
 * The assign verb with the real calendar listener wired to a projector whose backend fails every write.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskProjectionService::class)]
#[CoversClass(\OCA\OpenRegister\Listener\TaskCalendarProjectionListener::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
class TaskCalendarOutageTest extends TestCase {

	/**
	 * Every warning the projection logged, with its context.
	 *
	 * @var array<int, array{message: string, context: array<string, mixed>}>
	 */
	public array $warnings = [];

	/**
	 * Every audit row written.
	 *
	 * @var array<int, TaskAudit>
	 */
	private array $audited = [];

	/**
	 * Spec scenario: a calendar outage does not stop an approval. The assignment succeeds, is audited, the task is the assignee's, the failure is logged naming the task.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#scenario-a-calendar-outage-does-not-stop-an-approval
	 */
	public function testACalendarOutageDoesNotStopTheAssignment(): void {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-7');
		$task->setState(Task::STATE_ENABLED);
		$task->setIsTerminal(false);
		$task->setPerformerType(Task::PERFORMER_USER);
		$task->setRequester('rita');

		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findByUuid')->willReturn($task);
		$tasks->method('update')->willReturnArgument(0);
		$tasks->method('updateIfOpen')->willReturn(true);

		$audits = $this->createMock(TaskAuditMapper::class);
		$audits->method('insert')->willReturnCallback(
			function (TaskAudit $entry): TaskAudit {
				$this->audited[] = $entry;

				return $entry;
			}
		);

		$calendar = $this->createMock(TaskCalendarProjector::class);
		$calendar->expects($this->once())->method('project')->willThrowException(new RuntimeException('CalDAV backend is down'));

		$test = $this;
		$logger = new class($test) extends AbstractLogger {
			public function __construct(
				private readonly TaskCalendarOutageTest $test,
			) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->test->warnings[] = ['message' => (string)$message, 'context' => $context];
			}
		};

		$listener = new TaskCalendarProjectionListener(projections: new TaskProjectionService(calendar: $calendar, tasks: $tasks, logger: $logger));
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$transitions = 0;
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($listener, &$transitions): void {
				if ($event instanceof TaskTransitionedEvent) {
					$transitions++;
				}

				$listener->handle($event);
			}
		);

		$service = new TaskService(
			authorization: $this->createMock(TaskAuthorizationService::class),
			services: new TaskLifecycleServices(
				tables: new TaskTables(
					tasks: $tasks,
					candidates: $this->createMock(TaskCandidateMapper::class),
					relations: $this->createMock(TaskRelationMapper::class),
					audits: $audits
				),
				commit: new TaskCommit(db: $this->createMock(IDBConnection::class), logger: new NullLogger(), dispatcher: $dispatcher),
				intake: new TaskIntake(builder: new TaskBuilder()),
				resolver: $this->createMock(TaskPerformerResolver::class)
			)
		);

		$assigned = $service->assign(ref: new TaskActorRef(uuid: 't-7', actor: 'rita'), assignee: 'bob');

		$this->assertSame('bob', $assigned->getAssignee(), 'the task is the assignee\'s, so it is in their inbox');
		$this->assertSame(Task::STATE_ACTIVE, $assigned->getState());
		$this->assertSame(['assign'], array_map(static fn (TaskAudit $entry): string => (string)$entry->getAction(), $this->audited), 'the assignment is on the audit');
		$this->assertSame(1, $transitions, 'the calendar was asked once');
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('t-7', $this->warnings[0]['message'], 'the failure names the task');
		$this->assertStringContainsString('CalDAV backend is down', $this->warnings[0]['message']);
		$this->assertSame('t-7', $this->warnings[0]['context']['task']);
	}//end testACalendarOutageDoesNotStopTheAssignment()
}//end class
