<?php

/**
 * Four task-side mappers against the tables the app's migrations create.
 *
 * The blocker, relation, candidate and audit mappers of tasks were only reached
 * through mocked query builders. These tests run their queries as SQL on
 * `openregister_tasks`, `openregister_task_relations`,
 * `openregister_task_candidates` and `openregister_task_audit`: which blockers
 * are still open, the tasks a blocker holds, a task's relations by object and
 * role, a candidate set replaced, and the append-only audit.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapper;
use OCA\OpenRegister\Db\TaskBlockerMapper;
use OCA\OpenRegister\Db\TaskCandidate;
use OCA\OpenRegister\Db\TaskCandidateMapper;
use OCA\OpenRegister\Db\TaskRelation;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TaskBlockerMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskRelationMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskCandidateMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskAuditMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class TaskSideMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_tasks',
				'openregister_task_relations',
				'openregister_task_candidates',
				'openregister_task_audit',
			]
		);
	}//end setUp()

	/**
	 * Open blockers are the given uuids of tasks not yet terminal; blanks and repeats are ignored.
	 *
	 * @return void
	 */
	public function testBlockers(): void {
		$rows = [
			['t-open', false, null],
			['t-done', true, null],
			['t-held-1', false, 't-open'],
			['t-held-2', true, 't-open'],
			['t-held-3', false, 't-done'],
		];
		foreach ($rows as [$uuid, $terminal, $blockedBy]) {
			$this->database->insert('openregister_tasks', ['uuid' => $uuid, 'is_terminal' => $terminal ? 1 : 0, 'blocked_by' => $blockedBy]);
		}

		$mapper = new TaskBlockerMapper(db: $this->database->idbConnection());
		$open   = $mapper->openBlockerUuids(uuids: ['t-open', 't-done', '', 't-open', 't-missing', 't-held-1']);
		sort($open);
		self::assertSame(['t-held-1', 't-open'], $open);
		self::assertSame([], $mapper->openBlockerUuids(uuids: ['', '']));
		self::assertSame([], $mapper->openBlockerUuids(uuids: []));

		$held = array_map(static fn (Task $task): string => (string) $task->getUuid(), $mapper->findOpenBlockedBy(blockerUuid: 't-open'));
		self::assertSame(['t-held-1'], $held);
		self::assertCount(1, $mapper->findOpenBlockedBy(blockerUuid: 't-done'));
		self::assertSame([], $mapper->findOpenBlockedBy(blockerUuid: 't-held-1'));
	}//end testBlockers()

	/**
	 * A task's relations, and an object's relations narrowed by role when given.
	 *
	 * @return void
	 */
	public function testRelations(): void {
		$mapper = new TaskRelationMapper(db: $this->database->idbConnection());
		foreach ([[1, 'obj-a', 'subject'], [1, 'obj-b', 'context'], [2, 'obj-a', 'context'], [3, 'obj-a', 'subject']] as [$task, $object, $role]) {
			$relation = new TaskRelation();
			$relation->setTaskId($task);
			$relation->setObjectUuid($object);
			$relation->setRole($role);
			$mapper->insert(entity: $relation);
		}

		$pairs = static function (array $rows): array {
			$pairs = array_map(static fn (TaskRelation $row): string => $row->getTaskId().'/'.$row->getObjectUuid(), $rows);
			sort($pairs);
			return $pairs;
		};
		self::assertSame(['1/obj-a', '1/obj-b'], $pairs($mapper->findForTask(taskId: 1)));
		self::assertSame(['1/obj-a', '2/obj-a', '3/obj-a'], $pairs($mapper->findByObject(objectUuid: 'obj-a')));
		self::assertSame(['1/obj-a', '3/obj-a'], $pairs($mapper->findByObject(objectUuid: 'obj-a', role: 'subject')));
		self::assertSame([], $mapper->findForTask(taskId: 9));
	}//end testRelations()

	/**
	 * Replacing a task's candidates drops only its old ones.
	 *
	 * @return void
	 */
	public function testCandidatesReplaced(): void {
		$mapper = new TaskCandidateMapper(db: $this->database->idbConnection());
		$mapper->replaceForTask(taskId: 1, candidates: [['kind' => 'user', 'ref' => 'jan']]);
		$mapper->replaceForTask(taskId: 2, candidates: [['kind' => 'group', 'ref' => 'team']]);
		$mapper->replaceForTask(taskId: 1, candidates: [['kind' => 'user', 'ref' => 'piet'], ['kind' => 'group', 'ref' => 'admin']]);

		$refs = static function (array $rows): array {
			$refs = array_map(static fn (TaskCandidate $row): string => $row->getKind().':'.$row->getRef(), $rows);
			sort($refs);
			return $refs;
		};
		self::assertSame(['group:admin', 'user:piet'], $refs($mapper->findForTask(taskId: 1)));
		self::assertSame(['group:team'], $refs($mapper->findForTask(taskId: 2)));

		$mapper->replaceForTask(taskId: 1, candidates: []);
		self::assertSame([], $mapper->findForTask(taskId: 1));
		self::assertCount(1, $mapper->findForTask(taskId: 2));
	}//end testCandidatesReplaced()

	/**
	 * An audit entry for the given task.
	 *
	 * @param int $task The task id.
	 *
	 * @return TaskAudit
	 */
	private static function auditEntry(int $task): TaskAudit {
		$entry = new TaskAudit();
		$entry->setTaskId($task);
		$entry->setAction('claim');
		return $entry;
	}//end auditEntry()

	/**
	 * Entries are appended with a creation time and read per task in id order; update, delete and another entity are refused.
	 *
	 * @return void
	 */
	public function testAuditAppendOnly(): void {
		$mapper = new TaskAuditMapper(db: $this->database->idbConnection());
		$first  = $mapper->insert(entity: self::auditEntry(1));
		$mapper->insert(entity: self::auditEntry(2));
		$given = self::auditEntry(1);
		$given->setCreated(new DateTime('2026-01-02 03:04:05'));
		$third = $mapper->insert(entity: $given);

		self::assertNotNull($first->getCreated());
		self::assertSame('2026-01-02 03:04:05', $third->getCreated()->format('Y-m-d H:i:s'));
		self::assertSame(
			[$first->getId(), $third->getId()],
			array_map(static fn (TaskAudit $row): int => $row->getId(), $mapper->findForTask(taskId: 1))
		);

		foreach (['update', 'delete'] as $method) {
			try {
				$mapper->$method($first);
				self::fail($method.' was accepted');
			} catch (LogicException $refusal) {
				self::assertStringContainsString('append-only', $refusal->getMessage());
			}
		}

		$this->expectException(InvalidArgumentException::class);
		$mapper->insert(entity: new TaskCandidate());
	}//end testAuditAppendOnly()
}//end class
