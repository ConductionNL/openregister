<?php

/**
 * TaskRelationMapper over a fluent query-builder double: the relations of a
 * task, and the relations pointing at an object with and without a role.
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
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-generic-anchor-plus-typed-relations
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TaskRelation;
use OCA\OpenRegister\Db\TaskRelationMapper;
use OCA\OpenRegister\Tests\Support\ResultRowReaderTrait;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Task relations mapper.
 */
class TaskRelationMapperTest extends TestCase {
	use ResultRowReaderTrait;

	private IQueryBuilder&MockObject $qb;

	private TaskRelationMapper $mapper;

	/** @var array<int, string> the fluent calls, in order */
	private array $calls = [];

	/** @var array<int, string> the table each from() named */
	private array $tables = [];

	/** @var array<int, array{0: string, 1: mixed}> each eq() as [column, parameter] */
	private array $conditions = [];

	/** @var array<int, mixed> the value of each named parameter, in order */
	private array $parameters = [];

	/** @var array<int, array<string, mixed>> rows the next query answers */
	private array $rows = [];

	protected function setUp(): void {
		parent::setUp();
		$db = $this->createMock(IDBConnection::class);
		$this->qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'where', 'andWhere'] as $fluent) {
			$this->qb->method($fluent)->willReturnCallback(function () use ($fluent): IQueryBuilder {
				$this->calls[] = $fluent;
				return $this->qb;
			});
		}

		$this->qb->method('from')->willReturnCallback(function (string $table): IQueryBuilder {
			$this->tables[] = $table;
			return $this->qb;
		});
		$this->qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
			$this->parameters[] = $value;
			return ':p'.count($this->parameters);
		});
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(function (string $column, mixed $parameter): string {
			$this->conditions[] = [$column, $parameter];
			return $column.' = '.$parameter;
		});
		$this->qb->method('expr')->willReturn($expr);
		$this->qb->method('executeQuery')->willReturnCallback(function (): IResult {
			$result = $this->createMock(IResult::class);
			$queue = $this->rows;
			$next = static function () use (&$queue): mixed {
				return array_shift($queue) ?? false;
			};

			// QBMapper reads with fetchAssociative() from NC 35 and fetch() up to
			// NC 34; the trait stubs both from one queue.
			$this->stubRowReader($result, $next);
			return $result;
		});
		$db->method('getQueryBuilder')->willReturn($this->qb);

		$this->mapper = new TaskRelationMapper($db);
	}//end setUp()

	/**
	 * A relation row.
	 *
	 * @param int    $id   The row id.
	 * @param string $role The relation role.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(int $id, string $role): array {
		return [
			'id' => $id,
			'task_id' => 7,
			'role' => $role,
			'object_uuid' => 'contract-1',
			'register_id' => 2,
			'schema_id' => 3,
		];
	}//end row()

	public function testFindForTaskSelectsOnTheTaskIdAndHydratesEveryRow(): void {
		$this->rows = [$this->row(1, 'subject'), $this->row(2, 'reference')];

		$found = $this->mapper->findForTask(taskId: 7);

		$this->assertSame(['openregister_task_relations'], $this->tables);
		$this->assertSame([['task_id', ':p1']], $this->conditions);
		$this->assertSame([7], $this->parameters);
		$this->assertNotContains('andWhere', $this->calls);
		$this->assertCount(2, $found);
		$this->assertContainsOnlyInstancesOf(TaskRelation::class, $found);
		$this->assertSame(['subject', 'reference'], array_map(static fn (TaskRelation $r): ?string => $r->getRole(), $found));
		$this->assertSame(7, $found[0]->getTaskId());
		$this->assertSame('contract-1', $found[1]->getObjectUuid());
	}//end testFindForTaskSelectsOnTheTaskIdAndHydratesEveryRow()

	public function testFindForTaskWithoutRelationsIsEmpty(): void {
		$this->rows = [];

		$this->assertSame([], $this->mapper->findForTask(taskId: 99));
		$this->assertSame([99], $this->parameters);
	}//end testFindForTaskWithoutRelationsIsEmpty()

	public function testFindByObjectWithoutRoleMatchesOnlyTheObject(): void {
		$this->rows = [$this->row(1, 'subject')];

		$found = $this->mapper->findByObject(objectUuid: 'contract-1');

		$this->assertSame([['object_uuid', ':p1']], $this->conditions);
		$this->assertSame(['contract-1'], $this->parameters);
		$this->assertNotContains('andWhere', $this->calls);
		$this->assertCount(1, $found);
		$this->assertSame('contract-1', $found[0]->getObjectUuid());
	}//end testFindByObjectWithoutRoleMatchesOnlyTheObject()

	public function testFindByObjectWithRoleNarrowsOnTheRole(): void {
		$this->rows = [$this->row(4, 'subject')];

		$found = $this->mapper->findByObject(objectUuid: 'contract-1', role: 'subject');

		$this->assertSame([['object_uuid', ':p1'], ['role', ':p2']], $this->conditions);
		$this->assertSame(['contract-1', 'subject'], $this->parameters);
		$this->assertSame(['select', 'where', 'andWhere'], $this->calls);
		$this->assertSame('subject', $found[0]->getRole());
		$this->assertSame(4, $found[0]->getId());
	}//end testFindByObjectWithRoleNarrowsOnTheRole()
}//end class
