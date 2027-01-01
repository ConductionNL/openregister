<?php

/**
 * Annotating a terminal task with metadata keys.
 *
 * The requester and an administrator may annotate a completed or cancelled
 * task; an open task is edited instead, the engine's own keys are refused,
 * and anyone else is refused before anything is written.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskCandidateMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCA\OpenRegister\Service\Task\TaskCommit;
use OCA\OpenRegister\Service\Task\TaskEdit;
use OCA\OpenRegister\Service\Task\TaskIntake;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskPerformerResolver;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTables;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The annotate verb of the task service, over the real authorization rules.
 */
#[CoversClass(TaskService::class)]
#[CoversClass(TaskEdit::class)]
#[CoversClass(TaskAuthorizationService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskIntake::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskLifecycleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTables::class)]
class TaskAnnotateTest extends TestCase {

	/**
	 * The task table.
	 *
	 * @var TaskMapper&MockObject
	 */
	private TaskMapper&MockObject $tasks;

	/**
	 * The audit table.
	 *
	 * @var TaskAuditMapper&MockObject
	 */
	private TaskAuditMapper&MockObject $audits;

	/**
	 * The connection the transaction runs on.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The audit entries written.
	 *
	 * @var array<int, TaskAudit>
	 */
	private array $written = [];

	/**
	 * Mock the tables and collect the audit entries.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks = $this->createMock(TaskMapper::class);
		$this->audits = $this->createMock(TaskAuditMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->written = [];
		$this->audits->method('insert')->willReturnCallback(
			function (TaskAudit $entry): TaskAudit {
				$this->written[] = $entry;

				return $entry;
			}
		);
		$this->tasks->method('update')->willReturnCallback(static fn (Task $task): Task => $task);
	}//end setUp()

	/**
	 * A group backend in which root is the only administrator.
	 *
	 * @return IGroupManager The mock.
	 */
	private function groupBackend(): IGroupManager {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'root');
		$manager->method('groupExists')->willReturn(true);
		$manager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => ($uid === 'greta' && $gid === 'reviewers')
		);

		return $manager;
	}//end groupBackend()

	/**
	 * @return TaskService The service over the real authorization rules.
	 */
	private function service(): TaskService {
		return new TaskService(
			authorization: new TaskAuthorizationService(groupManager: $this->groupBackend()),
			services: new TaskLifecycleServices(
				tables: new TaskTables(
					tasks: $this->tasks,
					candidates: $this->createMock(TaskCandidateMapper::class),
					relations: $this->createMock(TaskRelationMapper::class),
					audits: $this->audits
				),
				commit: new TaskCommit(
					db: $this->db,
					logger: new NullLogger()
				),
				intake: new TaskIntake(
					builder: new TaskBuilder()
				),
				resolver: $this->createMock(TaskPerformerResolver::class)
			)
		);
	}//end service()

	/**
	 * A task requested by rita, assigned to alice, offered to reviewers.
	 *
	 * @param bool $terminal Whether the task is completed.
	 *
	 * @return Task The task.
	 */
	private function task(bool $terminal=true): Task {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-7');
		$task->setState(Task::STATE_ACTIVE);
		$task->setIsTerminal(false);
		if ($terminal === true) {
			$task->setState(Task::STATE_COMPLETED);
			$task->setIsTerminal(true);
		}

		$task->setPerformerType(Task::PERFORMER_USER);
		$task->setAssignee('alice');
		$task->setRequester('rita');
		$task->setCandidateGroups(['reviewers']);
		$task->setTitle('Advice on the permit');
		$task->setMetadata(['route' => 'consultation']);
		$this->tasks->method('findByUuid')->willReturn($task);

		return $task;
	}//end task()

	/**
	 * The requester's annotation is merged in, audited and leaves the state.
	 *
	 * @return void
	 */
	public function testTheRequesterAnnotatesATerminalTask(): void {
		$task = $this->task();
		$this->db->expects($this->once())->method('commit');

		$annotated = $this->service()->annotate(
			ref: new TaskActorRef(uuid: 't-7', actor: 'rita'),
			metadata: ['processedAt' => '2026-12-29T10:00:00+00:00'],
		);

		$this->assertSame(['route' => 'consultation', 'processedAt' => '2026-12-29T10:00:00+00:00'], $annotated->getMetadata());
		$this->assertSame(Task::STATE_COMPLETED, $annotated->getState());
		$this->assertSame($task, $annotated);
		$this->assertCount(1, $this->written);
		$this->assertSame('annotate', $this->written[0]->getAction());
		$this->assertTrue($this->written[0]->getAuthorized());
		$this->assertSame('rita', $this->written[0]->getActor());
		$this->assertSame('Annotated: processedAt.', $this->written[0]->getReason());
	}//end testTheRequesterAnnotatesATerminalTask()

	/**
	 * An administrator may annotate, and a key set to null is removed.
	 *
	 * @return void
	 */
	public function testAnAdministratorRemovesAKey(): void {
		$this->task();

		$annotated = $this->service()->annotate(ref: new TaskActorRef(uuid: 't-7', actor: 'root'), metadata: ['route' => null]);

		$this->assertNull($annotated->getMetadata());
		$this->assertSame('Annotated: route.', $this->written[0]->getReason());
	}//end testAnAdministratorRemovesAKey()

	/**
	 * An annotation that changes nothing writes nothing.
	 *
	 * @return void
	 */
	public function testAnUnchangedAnnotationWritesNothing(): void {
		$this->task();
		$this->tasks->expects($this->never())->method('update');

		$annotated = $this->service()->annotate(ref: new TaskActorRef(uuid: 't-7', actor: 'rita'), metadata: ['route' => 'consultation']);

		$this->assertSame(['route' => 'consultation'], $annotated->getMetadata());
		$this->assertSame([], $this->written);
	}//end testAnUnchangedAnnotationWritesNothing()

	/**
	 * An open task is edited, not annotated.
	 *
	 * @return void
	 */
	public function testAnOpenTaskIsRefused(): void {
		$this->task(terminal: false);
		$this->tasks->expects($this->never())->method('update');

		$this->expectException(TaskConflictException::class);
		$this->expectExceptionMessage('still open');
		$this->service()->annotate(ref: new TaskActorRef(uuid: 't-7', actor: 'rita'), metadata: ['processedAt' => 'now']);
	}//end testAnOpenTaskIsRefused()

	/**
	 * The engine's own keys, an empty annotation and a list are refused.
	 *
	 * @return array<string, array{0: array<mixed>}>
	 */
	public static function refusedAnnotations(): array {
		return [
			'an engine key'   => [['outcomes' => ['approve']]],
			'removing one'    => [['consumedAt' => null]],
			'nothing at all'  => [[]],
			'a list of keys'  => [['processedAt']],
		];
	}//end refusedAnnotations()

	/**
	 * A refused annotation writes nothing and leaves the metadata.
	 *
	 * @param array<mixed> $metadata The refused annotation.
	 *
	 * @return void
	 */
	#[DataProvider('refusedAnnotations')]
	public function testARefusedAnnotationWritesNothing(array $metadata): void {
		$task = $this->task();
		$this->tasks->expects($this->never())->method('update');

		try {
			$this->service()->annotate(ref: new TaskActorRef(uuid: 't-7', actor: 'rita'), metadata: $metadata);
			$this->fail('The annotation was accepted.');
		} catch (TaskValidationException) {
			$this->assertSame(['route' => 'consultation'], $task->getMetadata());
			$this->assertSame([], $this->written);
		}
	}//end testARefusedAnnotationWritesNothing()

	/**
	 * The assignee, a pool member and a stranger may not annotate; the denial is audited.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refusedActors(): array {
		return [
			'the assignee'  => ['alice'],
			'a pool member' => ['greta'],
			'a stranger'    => ['mallory'],
		];
	}//end refusedActors()

	/**
	 * Only the requester or an administrator annotates.
	 *
	 * @param string $uid The refused identity.
	 *
	 * @return void
	 */
	#[DataProvider('refusedActors')]
	public function testOnlyTheRequesterOrAnAdministratorAnnotates(string $uid): void {
		$task = $this->task();
		$this->tasks->expects($this->never())->method('update');

		try {
			$this->service()->annotate(ref: new TaskActorRef(uuid: 't-7', actor: $uid), metadata: ['processedAt' => 'now']);
			$this->fail(sprintf("'%s' annotated the task.", $uid));
		} catch (TaskAccessDeniedException) {
			$this->assertSame(['route' => 'consultation'], $task->getMetadata());
			$this->assertCount(1, $this->written);
			$this->assertSame('annotate', $this->written[0]->getAction());
			$this->assertFalse($this->written[0]->getAuthorized());
		}
	}//end testOnlyTheRequesterOrAnAdministratorAnnotates()
}//end class
