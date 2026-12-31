<?php

/**
 * TaskMapper's query vocabulary, walked without a database.
 *
 * Each public query is a distinct question the service or the inbox asks;
 * these tests walk each one's builder code and pin the predicate that makes
 * it correct: the conditional claim and update carry the openness guard, the
 * pooled scope carries the candidate EXISTS, the overdue filter carries the
 * COALESCE, the sorts carry a stable tiebreak, and the type guards refuse a
 * foreign entity by name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxAnchor;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The mapper's builder code paths.
 */
#[CoversClass(\OCA\OpenRegister\Db\TaskMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class TaskMapperQueriesTest extends TestCase {
	use FluentQueryBuilderTrait;

	/**
	 * A stored task row as the database returns it.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(): array {
		return [
			'id' => 7,
			'uuid' => 't-7',
			'state' => Task::STATE_ACTIVE,
			'is_terminal' => 0,
			'performer_type' => 'user',
			'assignee' => 'alice',
			'priority' => 'normal',
			'candidate_users' => '["pat"]',
			'created' => '2026-09-01 10:00:00',
		];
	}//end row()

	/**
	 * findByUuid maps one row to a Task, and throws on none.
	 *
	 * @return void
	 */
	public function testFindByUuidMapsARowAndThrowsOnNone(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [$this->row()]));
		$task = $mapper->findByUuid(uuid: 't-7');
		$this->assertSame('t-7', $task->getUuid());
		$this->assertSame(['pat'], $task->getCandidateUsers());
		$this->assertTrue($this->saw('expr.eq', 'uuid'));

		$this->expectException(DoesNotExistException::class);
		(new TaskMapper(db: $this->connectionWith(rows: [])))->findByUuid(uuid: 'ghost');
	}//end testFindByUuidMapsARowAndThrowsOnNone()

	/**
	 * claim is ONE conditional update: it sets the assignee and active state
	 * and guards on `is_terminal` plus an empty assignee; the affected-row
	 * count decides who won.
	 *
	 * @return void
	 */
	public function testClaimIsAConditionalUpdateDecidedByTheRowCount(): void {
		$winner = new TaskMapper(db: $this->connectionWith(affectedRows: 1));
		$this->assertTrue($winner->claim(taskId: 7, uid: 'bob'));
		$this->assertTrue($this->saw('set', 'assignee'));
		$this->assertTrue($this->saw('set', 'state'));
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));
		$this->assertTrue($this->saw('expr.isNull', 'assignee'));

		$loser = new TaskMapper(db: $this->connectionWith(affectedRows: 0));
		$this->assertFalse($loser->claim(taskId: 7, uid: 'carol'));
	}//end testClaimIsAConditionalUpdateDecidedByTheRowCount()

	/**
	 * updateIfOpen writes only the changed fields, guards on `is_terminal`,
	 * and reports whether the open row was hit.
	 *
	 * @return void
	 */
	public function testUpdateIfOpenWritesChangedFieldsUnderTheOpennessGuard(): void {
		$task = new Task();
		$task->setId(7);
		$task->setUuid('t-7');
		$task->resetUpdatedFields();
		$task->setState(Task::STATE_COMPLETED);
		$task->setOutcome('approved');

		$mapper = new TaskMapper(db: $this->connectionWith(affectedRows: 1));
		$this->assertTrue($mapper->updateIfOpen(task: $task));
		$this->assertTrue($this->saw('set', 'state'));
		$this->assertTrue($this->saw('set', 'outcome'));
		$this->assertTrue($this->saw('set', 'updated'));
		$this->assertFalse($this->saw('set', 'title'), 'an untouched field is not written');
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));

		$this->assertFalse((new TaskMapper(db: $this->connectionWith(affectedRows: 0)))->updateIfOpen(task: $task));
	}//end testUpdateIfOpenWritesChangedFieldsUnderTheOpennessGuard()

	/**
	 * A task without an id cannot be conditionally updated.
	 *
	 * @return void
	 */
	public function testUpdateIfOpenRefusesAnUnsavedTask(): void {
		$this->expectException(InvalidArgumentException::class);
		(new TaskMapper(db: $this->connectionWith()))->updateIfOpen(task: new Task());
	}//end testUpdateIfOpenRefusesAnUnsavedTask()

	/**
	 * insert stamps `created` and update stamps `updated`; both refuse a
	 * foreign entity by name.
	 *
	 * @return void
	 */
	public function testInsertAndUpdateStampAndGuardTheEntityType(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());
		$task = new Task();
		$task->setUuid('t-new');
		$task->setState(Task::STATE_AVAILABLE);
		$task->setPerformerType('user');

		$inserted = $mapper->insert(entity: $task);
		$this->assertNotNull($inserted->getCreated());
		$this->assertSame(77, $inserted->getId());

		$inserted->setTitle('renamed');
		$updated = $mapper->update(entity: $inserted);
		$this->assertNotNull($updated->getUpdated());

		try {
			$mapper->insert(entity: new FlowRun());
			$this->fail('A FlowRun was accepted by TaskMapper::insert.');
		} catch (InvalidArgumentException $refused) {
			$this->assertStringContainsString('Task entities only', $refused->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$mapper->update(entity: new FlowRun());
	}//end testInsertAndUpdateStampAndGuardTheEntityType()

	/**
	 * The sweep's task scan (task-expiry-and-outcomes D-3) selects only open
	 * rows that DECLARE a timeout behaviour, orders by the deadline, and is
	 * bounded by a floored batch limit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#scenario-a-task-without-a-declared-behaviour-is-left-alone
	 */
	public function testFindDueTimeoutsScansOpenDeclaredRowsBoundedAndOrdered(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [$this->row()]));
		$due = $mapper->findDueTimeouts(now: new \DateTime('2026-09-02 10:00:00'), limit: 200);
		$this->assertCount(1, $due);
		$this->assertSame('t-7', $due[0]->getUuid());
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));
		$this->assertTrue($this->saw('expr.isNotNull', 'on_timeout'));
		$this->assertTrue($this->saw('orderBy', 'expires_at'));
		$this->assertTrue($this->saw('setMaxResults', 200));

		// The batch limit is floored at one, never zero or negative.
		(new TaskMapper(db: $this->connectionWith(rows: [])))->findDueTimeouts(now: new \DateTime('2026-09-02 10:00:00'), limit: -5);
		$this->assertTrue($this->saw('setMaxResults', 1));
	}//end testFindDueTimeoutsScansOpenDeclaredRowsBoundedAndOrdered()

	/**
	 * The propagation read selects by run uuid AND openness — the structural
	 * half of "a standalone task survives everything".
	 *
	 * @return void
	 */
	public function testFindOpenByRunUuidSelectsByRunAndOpenness(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [$this->row()]));
		$open = $mapper->findOpenByRunUuid(runUuid: 'run-9');
		$this->assertCount(1, $open);
		$this->assertTrue($this->saw('expr.eq', 'run_uuid'));
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));
	}//end testFindOpenByRunUuidSelectsByRunAndOpenness()

	/**
	 * The kind read selects by kind AND openness, oldest first, and is bounded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-open-tasks-of-one-kind-can-be-listed-outside-an-inbox
	 */
	public function testFindOpenByKindSelectsByKindAndOpennessBoundedAndOrdered(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [$this->row()]));
		$open   = $mapper->findOpenByKind(kind: 'mandate-decision', limit: 50);
		$this->assertCount(1, $open);
		$this->assertTrue($this->saw('expr.eq', 'kind'));
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));
		$this->assertTrue($this->saw('orderBy', 'id'));
		$this->assertTrue($this->saw('setMaxResults', 50));

		// The limit is floored at one, never zero or negative.
		(new TaskMapper(db: $this->connectionWith(rows: [])))->findOpenByKind(kind: 'mandate-decision', limit: 0);
		$this->assertTrue($this->saw('setMaxResults', 1));
	}//end testFindOpenByKindSelectsByKindAndOpennessBoundedAndOrdered()

	/**
	 * The two routing reads: open counts and latest assignment per uid, and
	 * both short-circuit on an empty pool without touching the database.
	 *
	 * @return void
	 */
	public function testRoutingReadsGroupByAssigneeAndShortCircuitOnAnEmptyPool(): void {
		$counts = new TaskMapper(
			db: $this->connectionWith(rows: [['assignee' => 'anna', 'open_count' => '4'], ['assignee' => 'bert', 'open_count' => '1']])
		);
		$this->assertSame(['anna' => 4, 'bert' => 1], $counts->countOpenAssigned(uids: ['anna', 'bert']));
		$this->assertTrue($this->saw('groupBy', 'assignee'));

		$latest = new TaskMapper(db: $this->connectionWith(rows: [['assignee' => 'anna', 'latest_created' => '2026-08-30 10:00:00']]));
		$this->assertSame(['anna' => '2026-08-30 10:00:00'], $latest->latestAssignedAt(uids: ['anna']));

		$db = $this->connectionWith();
		$db->expects($this->never())->method('getQueryBuilder');
		$idle = new TaskMapper(db: $db);
		$this->assertSame([], $idle->countOpenAssigned(uids: []));
		$this->assertSame([], $idle->latestAssignedAt(uids: []));
	}//end testRoutingReadsGroupByAssigneeAndShortCircuitOnAnEmptyPool()

	/**
	 * The assigned scope filters on assignee; visibility for a non-admin
	 * adds the five-relationship disjunction; the page is bounded and has a
	 * stable tiebreak.
	 *
	 * @return void
	 */
	public function testFindInboxAssignedScopeForANonAdmin(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [$this->row()]));
		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice', groupIds: ['reviewers'], isAdmin: false));

		$page = $mapper->findInbox(criteria: $criteria, page: new ListQuery(limit: 25, offset: 50));

		$this->assertCount(1, $page);
		// An IN, not an eq: a typed assignee is stored as `type:id`, so the
		// caller's identity expands to the few strings that mean them.
		$this->assertTrue($this->saw('expr.in', 'assignee'));
		$this->assertTrue($this->saw('expr.eq', 'requester'), 'visibility disjunction present for a non-admin');
		$this->assertTrue($this->saw('setMaxResults', 25));
		$this->assertTrue($this->saw('setFirstResult', 50));
		$this->assertTrue($this->saw('orderBy', 'due_at'));
		$this->assertTrue($this->saw('addOrderBy', 'id'));
		// The watcher predicate is the cast LIKE; the pool predicate is the EXISTS.
		$this->assertTrue((bool)array_filter($this->functions, static fn (string $f): bool => str_contains($f, 'CAST(`watchers` AS CHAR) LIKE')));
		$this->assertTrue((bool)array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'EXISTS (SELECT 1 FROM')));
	}//end testFindInboxAssignedScopeForANonAdmin()

	/**
	 * An administrator gets no visibility narrowing; the pooled scope guards
	 * on an empty assignee plus the candidate EXISTS; watched uses the LIKE.
	 *
	 * @return void
	 */
	public function testFindInboxScopesForAnAdmin(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true, scope: TaskInboxCriteria::SCOPE_POOLED)));
		$this->assertTrue($this->saw('expr.isNull', 'assignee'));
		$this->assertFalse($this->saw('expr.eq', 'requester'), 'an admin is not narrowed by visibility');

		$this->calls = [];
		$this->functions = [];
		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true, scope: TaskInboxCriteria::SCOPE_WATCHED)));
		// The blocked-task subquery is a function too; the watcher match is
		// the one function besides it.
		$watched = array_values(array_filter($this->functions, static fn (string $sql): bool => $sql !== 'SELECT subquery'));
		$this->assertCount(1, $watched);
		$this->assertStringContainsString('LIKE', $watched[0]);

		$this->calls = [];
		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true, scope: TaskInboxCriteria::SCOPE_ALL)));
		$this->assertFalse($this->saw('expr.in', 'assignee'));
	}//end testFindInboxScopesForAnAdmin()

	/**
	 * A group task's unclaimed inbox, the read half of "a group task has no
	 * assignee until someone claims it": for a group member (not an admin)
	 * the pooled scope asks for an EMPTY assignee (null or '') AND a
	 * candidate row of kind group naming one of the caller's groups, so
	 * every member of the candidate group finds the unclaimed task there.
	 * The create half is TaskServiceTest::testAGroupTaskIsCreatedWithoutAnAssignee.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-group-task-has-no-assignee-until-someone-claims-it
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#scenario-a-role-position-is-a-group-task-with-no-assignee
	 */
	public function testAGroupMembersUnclaimedInboxAsksForNoAssigneeAndTheirGroup(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'pat', groupIds: ['reviewers'], scope: TaskInboxCriteria::SCOPE_POOLED)));

		$this->assertTrue($this->saw('expr.isNull', 'assignee'));
		$this->assertTrue($this->saw('expr.eq', 'assignee'));
		$membership = array_values(array_filter($this->functions, static fn (string $sql): bool => str_contains($sql, 'openregister_task_candidates')));
		$this->assertNotSame([], $membership);
		$this->assertStringContainsString("`tc`.`kind` = 'group' AND `tc`.`ref` IN (:p)", $membership[0]);
	}//end testAGroupMembersUnclaimedInboxAsksForNoAssigneeAndTheirGroup()

	/**
	 * Every filter lands in the WHERE clause, the overdue filter as the
	 * COALESCE comparison, and every sort key has its ORDER BY.
	 *
	 * @return void
	 */
	public function testFindInboxFiltersAndSortsInTheDatastore(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());
		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true, scope: TaskInboxCriteria::SCOPE_ALL), selection: new TaskInboxSelection(filter: new TaskInboxFilter(states: [Task::STATE_ACTIVE, Task::STATE_ENABLED], isTerminal: false, priority: 'high'), window: new TaskInboxDueWindow(overdueAt: new DateTime('2026-09-01T00:00:00+00:00')), anchor: new TaskInboxAnchor(objectUuid: 'obj-1'), order: new TaskInboxOrder(sort: TaskInboxCriteria::SORT_PRIORITY, sortDescending: true)));

		$mapper->findInbox(criteria: $criteria);

		$this->assertTrue($this->saw('expr.in', 'state'));
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'));
		$this->assertTrue($this->saw('expr.eq', 'priority'));
		$this->assertTrue($this->saw('expr.eq', 'object_uuid'));
		$this->assertTrue((bool)array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'COALESCE(`due_at`, `expires_at`) <')));
		$this->assertTrue((bool)array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'CASE `priority` WHEN')));

		$this->calls = [];
		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true), selection: new TaskInboxSelection(order: new TaskInboxOrder(sort: TaskInboxCriteria::SORT_CREATED))));
		$this->assertTrue($this->saw('orderBy', 'created'));
	}//end testFindInboxFiltersAndSortsInTheDatastore()

	/**
	 * `openFirst` orders by terminality before the chosen sort, so finished
	 * tasks come after every open one; without it the sort is the first key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-can-list-open-tasks-before-finished-ones
	 */
	public function testFindInboxCanPutOpenTasksFirst(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true), selection: new TaskInboxSelection(order: new TaskInboxOrder(openFirst: true))));
		$this->assertTrue($this->saw('orderBy', 'is_terminal'));
		$this->assertTrue($this->saw('addOrderBy', 'due_at'));
		$this->assertFalse($this->saw('orderBy', 'due_at'));

		$this->calls = [];
		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true)));
		$this->assertFalse($this->saw('orderBy', 'is_terminal'));
		$this->assertTrue($this->saw('orderBy', 'due_at'));
	}//end testFindInboxCanPutOpenTasksFirst()

	/**
	 * A month's tasks by deadline: with `sort=dueAt&openFirst=true` the first
	 * order key is terminality ASCENDING (false before true, so the open task
	 * due 7 October precedes the finished one due 6 October), then the
	 * deadline, then the id tiebreak.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-months-tasks-by-deadline
	 */
	public function testAMonthsTasksByDeadlineListTheOpenTaskFirst(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true), selection: new TaskInboxSelection(order: new TaskInboxOrder(sort: TaskInboxCriteria::SORT_DUE, openFirst: true))));

		$this->assertSame(['orderBy', 'is_terminal', 'ASC'], $this->orderings[0]);
		$this->assertSame('addOrderBy', $this->orderings[1][0]);
		$this->assertSame('ASC', $this->orderings[1][2]);
		$this->assertSame(['addOrderBy', 'id', 'ASC'], $this->orderings[array_key_last($this->orderings)]);
	}//end testAMonthsTasksByDeadlineListTheOpenTaskFirst()

	/**
	 * A due WINDOW becomes two comparisons over the SAME effective deadline
	 * the overdue filter uses.
	 *
	 * `overdueAt` cannot express a window: it is open-ended in the past by
	 * design, and "due this week" needs both ends. The COALESCE is shared on
	 * purpose, so a deadline-less task falls out of a window exactly as it
	 * falls out of overdue, with no separate null check to keep in step.
	 *
	 * @return void
	 */
	public function testFindInboxFiltersOnADueWindow(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true, scope: TaskInboxCriteria::SCOPE_ALL), selection: new TaskInboxSelection(window: new TaskInboxDueWindow(dueAfter: new DateTime('2026-09-01T00:00:00+00:00'), dueBefore: new DateTime('2026-09-08T00:00:00+00:00')))));

		$ge = array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'COALESCE(`due_at`, `expires_at`) >='));
		$lt = array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'COALESCE(`due_at`, `expires_at`) <'));
		$this->assertNotEmpty($ge, 'dueAfter must become a >= over the effective deadline');
		$this->assertNotEmpty($lt, 'dueBefore must become a < over the effective deadline');
	}//end testFindInboxFiltersOnADueWindow()

	/**
	 * Each end of the window is independent: one without the other filters
	 * on one side only, rather than being ignored.
	 *
	 * @return void
	 */
	public function testEachEndOfTheDueWindowStandsAlone(): void {
		$mapper = new TaskMapper(db: $this->connectionWith());

		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true), selection: new TaskInboxSelection(window: new TaskInboxDueWindow(dueAfter: new DateTime('2026-09-01T00:00:00+00:00')))));
		$this->assertNotEmpty(array_filter($this->functions, static fn (string $f): bool => str_contains($f, '>=')));

		$this->calls = [];
		$this->functions = [];
		$mapper->findInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'root', isAdmin: true)));
		$this->assertEmpty(
			array_filter($this->functions, static fn (string $f): bool => str_contains($f, 'COALESCE')),
			'no window and no overdue means no deadline predicate at all'
		);
	}//end testEachEndOfTheDueWindowStandsAlone()

	/**
	 * countInbox reads the total off the same predicates; no row is zero.
	 *
	 * @return void
	 */
	public function testCountInboxReadsTheTotal(): void {
		$counted = new TaskMapper(db: $this->connectionWith(rows: [['total' => '120']]));
		$this->assertSame(120, $counted->countInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice'))));
		// An IN, not an eq: a typed assignee is stored as `type:id`, so the
		// caller's identity expands to the few strings that mean them.
		$this->assertTrue($this->saw('expr.in', 'assignee'));

		$empty = new TaskMapper(db: $this->connectionWith(rows: []));
		$this->assertSame(0, $empty->countInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'alice'))));
	}//end testCountInboxReadsTheTotal()

	/**
	 * A pooled task is visible to the pool and to nobody else: for a caller
	 * who is not an administrator the list AND the total carry the same
	 * candidate-membership predicate, bound to that caller's own uid and
	 * groups. A group member matches the pooled task's group candidate row;
	 * a non-member (other groups, or none) cannot, and because the count is
	 * narrowed identically the total does not betray the task either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-a-pooled-task-is-visible-to-the-pool-and-to-nobody-else
	 */
	public function testAPooledTaskIsVisibleToThePoolAndToNobodyElse(): void {
		$membershipOf = function (): array {
			return array_values(array_filter($this->functions, static fn (string $sql): bool => str_contains($sql, 'openregister_task_candidates')));
		};

		$mapper = new TaskMapper(db: $this->connectionWith(rows: []));
		$member = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'pat', groupIds: ['reviewers'], scope: TaskInboxCriteria::SCOPE_ALL));
		$mapper->findInbox(criteria: $member);
		$listed = $membershipOf();
		$this->assertCount(1, $listed, 'the list is narrowed by candidate membership');
		$this->assertStringContainsString("`tc`.`kind` = 'group' AND `tc`.`ref` IN (:p)", $listed[0]);

		$this->functions = [];
		$mapper->countInbox(criteria: $member);
		$this->assertSame($listed, $membershipOf(), 'the total is narrowed by the same predicate as the list');

		// A caller in no group can only match a candidate row naming them.
		$this->functions = [];
		$mapper->countInbox(criteria: new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'nina', scope: TaskInboxCriteria::SCOPE_ALL)));
		$outsider = $membershipOf();
		$this->assertCount(1, $outsider);
		$this->assertStringNotContainsString("'group'", $outsider[0]);
	}//end testAPooledTaskIsVisibleToThePoolAndToNobodyElse()

	/**
	 * countOverdueOpen is the inbox's overdue comparison without the inbox:
	 * the SAME COALESCE over the effective deadline, plus the openness guard,
	 * and no visibility predicate because a metrics scrape has no user.
	 *
	 * @return void
	 */
	public function testCountOverdueOpenGuardsOnTerminalityAndTheSharedCoalesce(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: [['total' => '9']]));

		$this->assertSame(9, $mapper->countOverdueOpen(now: new DateTime('2026-09-11T09:00:00+00:00')));
		$this->assertTrue(
			(bool)array_filter($this->functions, static fn (string $f): bool => str_starts_with($f, 'COALESCE(`due_at`, `expires_at`) <')),
			'the gauge MUST use the one effective-deadline comparison, not a second definition of overdue'
		);
		$this->assertTrue($this->saw('expr.eq', 'is_terminal'), 'a terminal task is never open, however long its deadline has passed');
		$this->assertFalse($this->saw('expr.in', 'assignee'), 'an instance-wide gauge MUST NOT be scoped to a caller');

		$empty = new TaskMapper(db: $this->connectionWith(rows: []));
		$this->assertSame(0, $empty->countOverdueOpen(now: new DateTime('2026-09-11T09:00:00+00:00')));
	}//end testCountOverdueOpenGuardsOnTerminalityAndTheSharedCoalesce()
}//end class
