<?php

/**
 * TaskMapper's per-object list and the assignee's open-task page, on a migrated in-memory SQLite table.
 *
 * An object's tasks come in id order; an assignee's open tasks come in id
 * order after a cursor, without finished ones, within the limit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TaskMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
final class TaskMapperObjectAndAssigneeReadsTest extends TestCase {

	private const TABLE = 'openregister_tasks';

	/**
	 * The mapper under test.
	 *
	 * @var TaskMapper
	 */
	private TaskMapper $mapper;

	protected function setUp(): void {
		$database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper = new TaskMapper($database->idbConnection());

		$rows = [
			[1, 'obj-1', 'alice', false],
			[2, 'obj-2', 'alice', true],
			[3, 'obj-1', 'bob', false],
			[4, 'obj-2', 'alice', false],
			[5, null, 'alice', false],
			[6, 'obj-1', 'alice', false],
		];
		foreach ($rows as [$id, $object, $assignee, $terminal]) {
			$database->insert(
				self::TABLE,
				['id' => $id, 'uuid' => 'task-' . $id, 'object_uuid' => $object, 'assignee' => $assignee, 'is_terminal' => (int) $terminal]
			);
		}
	}//end setUp()

	private static function ids(array $tasks): array {
		return array_map(static fn (Task $task): int => (int) $task->getId(), $tasks);
	}//end ids()

	public function testAnObjectsTasksComeInIdOrder(): void {
		$this->assertSame([1, 3, 6], self::ids($this->mapper->findByObjectUuid('obj-1')));
		$this->assertSame([], $this->mapper->findByObjectUuid('obj-9'));
	}//end testAnObjectsTasksComeInIdOrder()

	public function testAnAssigneesOpenTasksArePagedAfterTheCursor(): void {
		$this->assertSame([1, 4], self::ids($this->mapper->findOpenAssignedTo('alice', 0, 2)), 'finished task 2 is left out');
		$this->assertSame([5, 6], self::ids($this->mapper->findOpenAssignedTo('alice', 4, 10)), 'the cursor itself is not repeated');
		$this->assertSame([3], self::ids($this->mapper->findOpenAssignedTo('bob', 0, 10)));
		$this->assertSame([], $this->mapper->findOpenAssignedTo('alice', 6, 10));
	}//end testAnAssigneesOpenTasksArePagedAfterTheCursor()
}//end class
