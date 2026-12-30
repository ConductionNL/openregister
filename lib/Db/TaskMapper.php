<?php

/**
 * Persistence for tasks.
 *
 * Two properties of this mapper are load-bearing for the spec rather than
 * conveniences:
 *
 * - `claim()` is a CONDITIONAL UPDATE — assign IF still unassigned — so two
 *   concurrent claims produce one assignee and one conflict, never a silent
 *   overwrite. The database decides the race, not PHP.
 * - The inbox reads (`findInbox`/`countInbox`) build visibility INTO the
 *   WHERE clause and share one predicate builder, so the page and the total
 *   cannot disagree and a total can never leak the existence of tasks the
 *   caller may not see (design D-9).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @template-extends QBMapper<Task>
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;

/**
 * Reads and writes tasks.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The sum of the inbox
 * predicates plus the portal seam's two party-scoped finders; each method is
 * small, and moving the party predicates to a second mapper would split the
 * one WHERE-clause vocabulary this class exists to keep together.
 * @SuppressWarnings(PHPMD.TooManyMethods) Same rule as the public count
 * below: one query per distinct question, and the sequence's ordinal read
 * (flow-approval-consolidation) is the twenty-seventh question, not a
 * design change.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) A mapper's public methods
 * are its query vocabulary, one per distinct question the service and the
 * inbox ask of the table (same reasoning as FlowRunMapper); two of them
 * (`watchersAsText`, `candidateMembershipSql`) are public so the
 * platform-dependent SQL is unit-testable without a database.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The length is that same vocabulary,
 * each question with its own documented query; splitting the table's reads over
 * two mappers would leave callers guessing which one asks what.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thirteen, one over the limit:
 * the query builder's types, the Task entity and its inbox criteria, the
 * paging contract, and the dispatcher plus TaskTerminalEvent that cancel a
 * task's business timers in the same write. Each is used by the questions
 * above; moving the terminal event out would let a task end without its
 * timers being told.
 *
 * @template-extends QBMapper<Task>
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
class TaskMapper extends QBMapper implements TaskMapperInterface {
	use StoredMomentTrait;

	/**
	 * The inbox's equality filters, in the order their predicates are added:
	 * criteria property => [column, parameter type].
	 *
	 * @var array<string, array{0: string, 1: int|string}>
	 */
	/**
	 * Most words of a search term that become predicates.
	 */
	public const MAX_TERM_WORDS = 8;

	private const EQUALITY_FILTERS = [
		'isTerminal' => ['is_terminal', IQueryBuilder::PARAM_BOOL],
		'priority' => ['priority', IQueryBuilder::PARAM_STR],
		'kind' => ['kind', IQueryBuilder::PARAM_STR],
		'objectUuid' => ['object_uuid', IQueryBuilder::PARAM_STR],
		'runUuid' => ['run_uuid', IQueryBuilder::PARAM_STR],
		'nodeId' => ['node_id', IQueryBuilder::PARAM_STR],
	];

	/**
	 * The table that holds flow runs, read to restrict tasks to one flow.
	 *
	 * @var string
	 */
	private const RUNS_TABLE = 'openregister_flow_runs';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 * @param IEventDispatcher|null $dispatcher Dispatches task terminality
	 *                                          (TaskTerminalEvent) so business
	 *                                          timers are cancelled in the same
	 *                                          operation. Nullable so the mapper
	 *                                          stays constructible without a
	 *                                          container.
	 */
	public function __construct(
		IDBConnection $db,
		private readonly ?IEventDispatcher $dispatcher = null,
	) {
		parent::__construct(db: $db, tableName: 'openregister_tasks', entityClass: Task::class);

	}//end __construct()

	/**
	 * Insert, stamping `created`.
	 *
	 * @param Entity $entity The task to insert.
	 *
	 * @return Task The inserted task, with its id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function insert(Entity $entity): Task {
		if ($entity instanceof Task === false) {
			throw new InvalidArgumentException('TaskMapper persists Task entities only.');
		}

		if ($entity->getCreated() === null) {
			$entity->setCreated(new DateTime());
		}

		return parent::insert(entity: $entity);
	}//end insert()

	/**
	 * Update, stamping `updated`.
	 *
	 * @param Entity $entity The task to update.
	 *
	 * @return Task The updated task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function update(Entity $entity): Task {
		if ($entity instanceof Task === false) {
			throw new InvalidArgumentException('TaskMapper persists Task entities only.');
		}

		$entity->setUpdated(new DateTime());

		$updated = parent::update(entity: $entity);
		$this->announceTerminality(task: $updated);

		return $updated;
	}//end update()

	/**
	 * Announce a terminal write (flow-business-timers D-9).
	 *
	 * Called from BOTH persistence paths — {@see update()} and
	 * {@see updateIfOpen()} — so the two choke points every terminal task
	 * write passes both dispatch, inside the caller's transaction, and a
	 * listener cancelling the task's business timers does so in the same
	 * operation that made the subject terminal. Idempotent listeners only:
	 * the event can fire more than once for one task.
	 *
	 * @param Task $task The task as persisted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	private function announceTerminality(Task $task): void {
		if ($this->dispatcher === null || $task->isInTerminalState() === false) {
			return;
		}

		$this->dispatcher->dispatchTyped(new TaskTerminalEvent(task: $task, committed: false));
	}//end announceTerminality()

	/**
	 * The due timeouts: non-terminal tasks past their enforcing deadline
	 * that DECLARE a timeout behaviour, earliest deadline first.
	 *
	 * A bounded, index-backed range scan (`or_tasks_open_expiry`), the same
	 * discipline as the timer scans (flow-business-timers design D-8): never
	 * a page of open rows filtered in PHP. A processed row leaves the scan
	 * because applying its behaviour makes it terminal.
	 *
	 * @param \DateTimeInterface $now The sweep instant.
	 * @param int $limit The batch limit.
	 *
	 * @return array<int, Task> The due tasks, earliest expiry first.
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#requirement-the-timer-sweep-enforces-a-declared-task-expiry
	 */
	#[\Override]
	public function findDueTimeouts(\DateTimeInterface $now, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->isNotNull('on_timeout'))
			->andWhere($qb->expr()->lte('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('expires_at', 'ASC')
			->setMaxResults(max(1, $limit));

		return $this->findEntities(query: $qb);
	}//end findDueTimeouts()

	/**
	 * A sequence's positions, in ordinal order.
	 *
	 * Ordinal order is the ONLY order that means anything to a sequence:
	 * never creation time, never id (flow-approval-consolidation).
	 *
	 * @param string $sequenceUuid The sequence uuid.
	 *
	 * @return array<int, Task> The sequence's tasks, lowest ordinal first.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	#[\Override]
	public function findBySequence(string $sequenceUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('sequence_uuid', $qb->createNamedParameter($sequenceUuid)))
			->orderBy('sequence_position', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findBySequence()

	/**
	 * Find a task by its public uuid.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return Task The task.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such task exists.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function findByUuid(string $uuid): Task {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $this->findEntity(query: $qb);
	}//end findByUuid()

	/**
	 * Every task carrying this external key.
	 *
	 * A caller that adds a task once per thing keys it, and asks this before
	 * adding it again.
	 *
	 * @param string $key The external key.
	 *
	 * @return array<int, Task> The tasks, oldest first.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	#[\Override]
	public function findByKey(string $key): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('task_key', $qb->createNamedParameter($key)))
			->orderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByKey()

	/**
	 * Every task on one object, open and finished, oldest first.
	 *
	 * Unscoped by caller: the published {@see \OCA\OpenRegister\Contract\ObjectTaskReaderInterface}
	 * leaves the object's read rights to its caller.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, Task> The tasks, oldest first.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
	 */
	#[\Override]
	public function findByObjectUuid(string $objectUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->orderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByObjectUuid()

	/**
	 * Update a task ONLY while it is still open: the conditional write every
	 * state-changing verb goes through.
	 *
	 * Two completions, or a completion and a cancellation, can both pass the
	 * in-memory terminality check and then race to the row. This statement
	 * carries `AND is_terminal = false`, so the database lets exactly one
	 * through and the other affects no row; the SERVICE turns that into a
	 * conflict rather than letting the second outcome overwrite the first.
	 *
	 * Mirrors QBMapper::update() field by field (updated fields only) with
	 * the extra predicate; a row id is required, as there.
	 *
	 * @param Task $task The task, with its setters already applied.
	 *
	 * @return boolean True when the open row was updated; false when the
	 *                 task had already been closed by someone else.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	#[\Override]
	public function updateIfOpen(Task $task): bool {
		$id = $task->getId();
		if ($id === null) {
			throw new InvalidArgumentException('A task must be persisted before it can be updated.');
		}

		$task->setUpdated(new DateTime());

		$won = ($this->openTaskUpdate(task: $task, id: $id)->executeStatement() === 1);
		if ($won === true) {
			$this->announceTerminality(task: $task);
		}

		return $won;
	}//end updateIfOpen()

	/**
	 * Write a task's changed fields only while its stored row ended `expired`.
	 *
	 * The reopening of a late answer: the conditional update lets exactly one
	 * caller reopen it, and refuses a row that is open or ended otherwise.
	 *
	 * @param Task $task The task, with its reopened state already applied.
	 *
	 * @return boolean True when the expired row was reopened.
	 *
	 * @spec openspec/changes/late-answer-reopens-expired-task/specs/task-expiry-and-outcomes/spec.md
	 */
	#[\Override]
	public function reopenIfExpired(Task $task): bool {
		$id = $task->getId();
		if ($id === null) {
			throw new InvalidArgumentException('A task must be persisted before it can be updated.');
		}

		$task->setUpdated(new DateTime());

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName());
		$this->setChangedFields(qb: $qb, task: $task);
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('outcome', $qb->createNamedParameter('expired')));

		return $qb->executeStatement() === 1;
	}//end reopenIfExpired()

	/**
	 * The UPDATE of a task's changed fields that only touches the row while it is open.
	 *
	 * @param Task $task The task, with its setters already applied.
	 * @param int  $id   Its row id.
	 *
	 * @return IQueryBuilder The update, ready to execute.
	 */
	private function openTaskUpdate(Task $task, int $id): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName());
		$this->setChangedFields(qb: $qb, task: $task);

		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));

		return $qb;
	}//end openTaskUpdate()

	/**
	 * Set every field the task changed, the id excepted, as QBMapper::update() does.
	 *
	 * @param IQueryBuilder $qb   The update under construction.
	 * @param Task          $task The task.
	 *
	 * @return void
	 */
	private function setChangedFields(IQueryBuilder $qb, Task $task): void {
		$properties = $task->getUpdatedFields();
		unset($properties['id']);

		foreach (array_keys($properties) as $property) {
			$getter = 'get' . ucfirst($property);
			$qb->set(
				$task->propertyToColumn(property: $property),
				$qb->createNamedParameter($task->$getter(), $this->getParameterTypeForProperty(entity: $task, property: $property))
			);
		}
	}//end setChangedFields()

	/**
	 * The `watchers` JSON column, readable as text on every platform.
	 *
	 * `Types::JSON` creates a `json` column on PostgreSQL, and `json LIKE
	 * text` is not an operator there (`operator does not exist: json ~~
	 * unknown`): without this cast every non-admin inbox request 500s on
	 * PostgreSQL. MySQL/MariaDB and SQLite cast with `AS CHAR`, PostgreSQL
	 * with `AS TEXT`, so the choice is by platform, the way MagicMapper does
	 * it for its metadata columns.
	 *
	 * @return string The platform-correct cast expression.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	#[\Override]
	public function watchersAsText(): string {
		$column = $this->quote(identifier: 'watchers');
		if ($this->isPostgres() === true) {
			return sprintf('CAST(%s AS TEXT)', $column);
		}

		return sprintf('CAST(%s AS CHAR)', $column);
	}//end watchersAsText()

	/**
	 * The correlated EXISTS over the candidate index, as SQL text.
	 *
	 * Public and parameter-agnostic so the shape is unit-testable: the
	 * caller supplies the placeholders it created on its own builder. Every
	 * kind the index holds is matched — a uid against `user`, the caller's
	 * groups against `group` AND against `role` (a role names the group of
	 * the same name, exactly as TaskAuthorizationService resolves it), so a
	 * role-only pool is visible to the people who may claim from it.
	 *
	 * @param string $uidPlaceholder The named parameter holding the caller's uid.
	 * @param string|null $groupsPlaceholder The named parameter holding the
	 *                                       caller's group ids, or null when
	 *                                       the caller has none.
	 *
	 * @return string The EXISTS predicate.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	#[\Override]
	public function candidateMembershipSql(string $uidPlaceholder, ?string $groupsPlaceholder): string {
		return sprintf(
			'EXISTS (SELECT 1 FROM %s %s WHERE %s = %s AND (%s))',
			$this->quote(identifier: '*PREFIX*openregister_task_candidates'),
			$this->quote(identifier: 'tc'),
			$this->quote(identifier: 'tc.task_id'),
			$this->quote(identifier: '*PREFIX*' . $this->getTableName() . '.id'),
			implode(' OR ', $this->candidateMembership(uidPlaceholder: $uidPlaceholder, groupsPlaceholder: $groupsPlaceholder))
		);
	}//end candidateMembershipSql()

	/**
	 * The ways a candidate row names the caller: as the user, or as one of their groups or roles.
	 *
	 * @param string      $uidPlaceholder    Placeholder bound to the caller's uid.
	 * @param string|null $groupsPlaceholder Placeholder bound to the caller's group ids, or null when they hold none.
	 *
	 * @return list<string> The alternatives, to be joined with OR.
	 */
	private function candidateMembership(string $uidPlaceholder, ?string $groupsPlaceholder): array {
		$kind = $this->quote(identifier: 'tc.kind');
		$ref = $this->quote(identifier: 'tc.ref');
		$membership = [
			sprintf("(%s = 'user' AND %s = %s)", $kind, $ref, $uidPlaceholder),
		];
		if ($groupsPlaceholder !== null) {
			$membership[] = sprintf("(%s = 'group' AND %s IN (%s))", $kind, $ref, $groupsPlaceholder);
			$membership[] = sprintf("(%s = 'role' AND %s IN (%s))", $kind, $ref, $groupsPlaceholder);
		}

		return $membership;
	}//end candidateMembership()

	/**
	 * Whether the connection speaks PostgreSQL.
	 *
	 * @return boolean True on PostgreSQL.
	 */
	private function isPostgres(): bool {
		return stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
	}//end isPostgres()

	/**
	 * Quote a (possibly dotted) identifier the way THIS platform wants it.
	 *
	 * Raw SQL handed to createFunction() bypasses the query builder's
	 * quoting, and a backtick is a syntax error on PostgreSQL, so every
	 * identifier in raw SQL goes through the platform's own quoter.
	 *
	 * @param string $identifier `column`, `alias.column` or `*PREFIX*table`.
	 *
	 * @return string The quoted identifier.
	 */
	private function quote(string $identifier): string {
		$platform = $this->db->getDatabasePlatform();
		$parts = [];
		foreach (explode('.', $identifier) as $part) {
			$parts[] = $platform->quoteIdentifier($part);
		}

		return implode('.', $parts);
	}//end quote()

	/**
	 * Atomically claim a task: assign IF still unassigned and still open.
	 *
	 * The whole race lives in this one statement. Both concurrent claimers
	 * run it; the database serialises them; exactly one affects a row. The
	 * loser gets `false`, and the SERVICE turns that into a conflict — never
	 * into a retry that overwrites.
	 *
	 * @param int $taskId The task's row id.
	 * @param string $uid The claiming user.
	 *
	 * @return boolean True when this caller won the claim.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	#[\Override]
	public function claim(int $taskId, string $uid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('assignee', $qb->createNamedParameter($uid))
			->set('state', $qb->createNamedParameter(Task::STATE_ACTIVE))
			->set('last_action', $qb->createNamedParameter('claim'))
			->set('updated', $qb->createNamedParameter(new DateTime(), IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($taskId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($this->unassigned(qb: $qb));

		return $qb->executeStatement() === 1;
	}//end claim()

	/**
	 * The task has no assignee: none, or the empty string.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression The predicate.
	 */
	private function unassigned(IQueryBuilder $qb): \OCP\DB\QueryBuilder\ICompositeExpression {
		return $qb->expr()->orX(
			$qb->expr()->isNull('assignee'),
			$qb->expr()->eq('assignee', $qb->createNamedParameter(''))
		);
	}//end unassigned()

	/**
	 * Every non-terminal task raised by one run.
	 *
	 * The propagation read: a run reached a terminal status and its open
	 * tasks must be terminated. Tasks with `run_uuid` null are structurally
	 * unreachable from here — the predicate is an equality on a non-null
	 * uuid — which is half of the "a standalone task survives everything"
	 * guarantee.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return array<int, Task> The open tasks carrying that run uuid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	#[\Override]
	public function findOpenByRunUuid(string $runUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));

		return $this->findEntities(query: $qb);
	}//end findOpenByRunUuid()

	/**
	 * The open tasks of one kind, oldest first, at most `$limit` of them.
	 *
	 * Reads the `(kind, is_terminal)` index. A caller that must revisit every
	 * open task of its own kind, outside any one person's inbox (an app that
	 * refreshes the candidates of its decisions after a role handover), asks
	 * this instead of paging inboxes.
	 *
	 * @param string $kind  The kind, as the creator named it.
	 * @param int    $limit The most tasks to return; floored at one.
	 *
	 * @return array<int, Task> The open tasks, ascending by id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-open-tasks-of-one-kind-can-be-listed-outside-an-inbox
	 */
	#[\Override]
	public function findOpenByKind(string $kind, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('kind', $qb->createNamedParameter($kind)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('id', 'ASC')
			->setMaxResults(max(1, $limit));

		return $this->findEntities(query: $qb);
	}//end findOpenByKind()

	/**
	 * One page of a person's open tasks, in id order after a watermark.
	 *
	 * Reads the `(assignee, is_terminal, due_at)` index; the substitution job
	 * pages through a person's work with it, a bounded number per run.
	 *
	 * @param string $uid     The assignee.
	 * @param int    $afterId Only tasks with a larger id (0 for the first page).
	 * @param int    $limit   The page size.
	 *
	 * @return array<int, Task> The open tasks, ascending by id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
	 */
	#[\Override]
	public function findOpenAssignedTo(string $uid, int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('assignee', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findOpenAssignedTo()

	/**
	 * Open-task counts per assignee, for the `least-loaded` strategy.
	 *
	 * @param array<int, string> $uids The candidate uids.
	 *
	 * @return array<string, int> Open-task count per uid; a uid with no open
	 *                            tasks is absent.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	#[\Override]
	public function countOpenAssigned(array $uids): array {
		if ($uids === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('assignee')
			->selectAlias($qb->func()->count('id'), 'open_count')
			->from($this->getTableName())
			->where($qb->expr()->in('assignee', $qb->createNamedParameter($uids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->groupBy('assignee');

		return array_map('intval', $this->perAssignee(qb: $qb, column: 'open_count'));
	}//end countOpenAssigned()

	/**
	 * One column of a query grouped by assignee, keyed by the assignee.
	 *
	 * @param IQueryBuilder $qb     The grouped query.
	 * @param string        $column The column to read.
	 *
	 * @return array<string, string> The value per assignee.
	 */
	private function perAssignee(IQueryBuilder $qb, string $column): array {
		$result = $qb->executeQuery();
		$values = [];
		while (($row = $result->fetch()) !== false) {
			$values[(string)$row['assignee']] = (string)$row[$column];
		}

		$result->closeCursor();

		return $values;
	}//end perAssignee()

	/**
	 * When each candidate was last handed a task, for `round-robin`.
	 *
	 * @param array<int, string> $uids The candidate uids.
	 *
	 * @return array<string, string> Latest task `created` per uid (SQL
	 *                               datetime string); a uid never assigned is
	 *                               absent, which round-robin reads as "next".
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	#[\Override]
	public function latestAssignedAt(array $uids): array {
		if ($uids === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('assignee')
			->selectAlias($qb->func()->max('created'), 'latest_created')
			->from($this->getTableName())
			->where($qb->expr()->in('assignee', $qb->createNamedParameter($uids, IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('assignee');

		return $this->perAssignee(qb: $qb, column: 'latest_created');
	}//end latestAssignedAt()

	/**
	 * One page of the inbox, filtered, sorted and paginated IN the datastore.
	 *
	 * @param TaskInboxCriteria $criteria What to list, for whom.
	 * @param ListQuery         $page     The page size and offset (25 from the start when omitted).
	 *
	 * @return array<int, Task> The page.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	#[\Override]
	public function findInbox(TaskInboxCriteria $criteria, ListQuery $page = new ListQuery(limit: 25, offset: 0)): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		$this->applyInboxPredicates(qb: $qb, criteria: $criteria);
		$this->applyInboxOrder(qb: $qb, criteria: $criteria);
		$qb->setMaxResults($page->limit)->setFirstResult($page->offset ?? 0);

		return $this->findEntities(query: $qb);
	}//end findInbox()

	/**
	 * The inbox total, over the SAME predicates as the page.
	 *
	 * This is what a badge count reads, so it must be one indexed query —
	 * and it must agree with `findInbox` by construction, which is why both
	 * call the one predicate builder.
	 *
	 * @param TaskInboxCriteria $criteria What to count, for whom.
	 *
	 * @return int The total.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	#[\Override]
	public function countInbox(TaskInboxCriteria $criteria): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'total')->from($this->getTableName());
		$this->applyInboxPredicates(qb: $qb, criteria: $criteria);

		return $this->totalOf(qb: $qb);
	}//end countInbox()

	/**
	 * The shared WHERE clause: scope, filters AND visibility, in the datastore.
	 *
	 * Visibility is part of the predicate — assignee, candidate-pool member,
	 * requester, watcher, or administrator — never a post-filter over a wider
	 * result, because a filtered-down page silently drops rows and a
	 * filtered-down total leaks what it excluded.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria What to select, for whom.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyInboxPredicates(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		$this->applyScope(qb: $qb, criteria: $criteria);
		$this->applyVisibility(qb: $qb, criteria: $criteria);
		$this->applyFilters(qb: $qb, criteria: $criteria);
		$this->applyExternalExclusion(qb: $qb, criteria: $criteria);
		$this->applyBlockedExclusion(qb: $qb, criteria: $criteria);
	}//end applyInboxPredicates()

	/**
	 * A task whose blocker is still open is in nobody's inbox and in nobody's total.
	 *
	 * Derived in the datastore from the blocker's terminality, never from a
	 * stored flag, so a blocker closed by any path (a verb, run termination,
	 * the timer sweep) releases its dependants on the next read. The subquery
	 * is uncorrelated; `uuid IS NOT NULL` keeps `NOT IN` from turning every
	 * row unknown. A read anchored to an object or a run skips it, for the
	 * reason {@see applyExternalExclusion()} gives: that is the case looking at
	 * its own work, and it must show what waits and on what.
	 *
	 * The portal seam calls it without criteria: a resident's task list is the
	 * only inbox an external task has, so a task the case holds back waits out
	 * of sight there too, always.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria|null $criteria Carries the anchors and `includeBlocked`; null for the portal seam.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	private function applyBlockedExclusion(IQueryBuilder $qb, TaskInboxCriteria|null $criteria = null): void {
		if ($criteria !== null && $this->keepsBlockedTasks(criteria: $criteria) === true) {
			return;
		}

		$openBlockers = $this->openBlockerUuidsSql(qb: $qb);
		$qb->andWhere(
			$qb->expr()->orX(
				$qb->expr()->isNull('blocked_by'),
				$qb->expr()->notIn('blocked_by', $qb->createFunction($openBlockers))
			)
		);
	}//end applyBlockedExclusion()

	/**
	 * The SQL of the uuids of every open task, its parameter bound on the outer query.
	 *
	 * @param IQueryBuilder $qb The outer query, which carries the parameter.
	 *
	 * @return string The subquery.
	 */
	private function openBlockerUuidsSql(IQueryBuilder $qb): string {
		$open = $this->db->getQueryBuilder();
		$open->select('blocker.uuid')
			->from($this->getTableName(), 'blocker')
			->where($open->expr()->eq('blocker.is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($open->expr()->isNotNull('blocker.uuid'));

		return $open->getSQL();
	}//end openBlockerUuidsSql()

	/**
	 * Whether a read keeps blocked tasks: it asked for them, or it is anchored
	 * to an object or a run.
	 *
	 * @param TaskInboxCriteria $criteria Carries the anchors and `includeBlocked`.
	 *
	 * @return bool True when the blocker exclusion stands aside.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	private function keepsBlockedTasks(TaskInboxCriteria $criteria): bool {
		return $criteria->includeBlocked === true || $criteria->objectUuid !== null || $criteria->runUuid !== null;
	}//end keepsBlockedTasks()

	/**
	 * An EXTERNAL task is in nobody's Nextcloud inbox and in nobody's total.
	 *
	 * The one read that admits it is the read anchored to its subject object
	 * (`objectUuid` set): that is the caseworker looking at the case, which is
	 * the visibility the spec grants inside the instance. Every other inbox
	 * shape (assigned, pooled, watched, all; administrator or not) excludes
	 * it in the datastore, so a badge count can never include a resident's
	 * ask. NULL performer types are legacy rows and stay visible.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the object anchor, when any.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-external-performer-type-is-portal-scoped-and-never-pooled
	 */
	private function applyExternalExclusion(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		if ($criteria->objectUuid !== null || $criteria->runUuid !== null) {
			// The run anchor joins the object anchor for the same reason. A
			// run that asked a resident through the portal DID ask somebody,
			// and a run's task list that hid the ask would report the run as
			// waiting on nothing. This is an audit view of one run, not an
			// inbox and not a badge count, so the rule the exclusion exists
			// to protect is untouched.
			return;
		}

		$qb->andWhere(
			$qb->expr()->orX(
				$qb->expr()->isNull('performer_type'),
				$qb->expr()->neq('performer_type', $qb->createNamedParameter(Task::PERFORMER_EXTERNAL))
			)
		);
	}//end applyExternalExclusion()

	/**
	 * One portal subject's open external tasks, oldest ask first.
	 *
	 * Subject-scoped in the WHERE clause, never post-filtered: the party
	 * reference, the performer type and non-terminality are all predicates,
	 * so a page and its count (see {@see countOpenExternalForParty()}) agree
	 * by construction and no other subject's row is ever fetched.
	 *
	 * @param string    $partyReference The stored party reference (`party:<ref>`).
	 * @param ListQuery $page           The page size and offset (25 from the start when omitted).
	 *
	 * @return array<int, Task> The page.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	#[\Override]
	public function findOpenExternalForParty(string $partyReference, ListQuery $page = new ListQuery(limit: 25, offset: 0)): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		$this->applyPartyPredicates(qb: $qb, partyReference: $partyReference);
		$qb->orderBy('created', 'ASC')->addOrderBy('id', 'ASC');
		$qb->setMaxResults($page->limit)->setFirstResult($page->offset ?? 0);

		return $this->findEntities(query: $qb);
	}//end findOpenExternalForParty()

	/**
	 * The total behind {@see findOpenExternalForParty()}, over the SAME predicates.
	 *
	 * @param string $partyReference The stored party reference.
	 *
	 * @return int The total.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	#[\Override]
	public function countOpenExternalForParty(string $partyReference): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'total')->from($this->getTableName());
		$this->applyPartyPredicates(qb: $qb, partyReference: $partyReference);

		return $this->totalOf(qb: $qb);
	}//end countOpenExternalForParty()

	/**
	 * Run a count query and read its `total`, 0 when it returns no row.
	 *
	 * @param IQueryBuilder $qb The count query.
	 *
	 * @return int The total.
	 */
	private function totalOf(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if ($row === false) {
			return 0;
		}

		return (int)$row['total'];
	}//end totalOf()

	/**
	 * The portal seam's predicate: this party's, external, still open, and not held back by an open blocker.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param string $partyReference The stored party reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	private function applyPartyPredicates(IQueryBuilder $qb, string $partyReference): void {
		$qb->andWhere($qb->expr()->eq('assignee', $qb->createNamedParameter($partyReference)));
		$qb->andWhere($qb->expr()->eq('performer_type', $qb->createNamedParameter(Task::PERFORMER_EXTERNAL)));
		$qb->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$this->applyBlockedExclusion(qb: $qb);
	}//end applyPartyPredicates()

	/**
	 * The scope half of the predicate: which relationship the list is about.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the scope and identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyScope(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		if ($criteria->runUuid !== null) {
			// A RUN ANCHOR REPLACES THE SCOPE. The run's tab asks what this
			// run asked, not what it asked me, and `scope` defaults to
			// `assigned` — so leaving the narrowing in place would answer a
			// different question and answer it with an empty list, which
			// reads as "this run asked nobody". Visibility is deliberately
			// NOT relaxed below: a caller still needs one of the sanctioned
			// relationships, and for the tasks a run raised that
			// relationship is `requester`, stamped by the engine with the
			// run's acting identity.
			return;
		}

		match ($criteria->scope) {
			TaskInboxCriteria::SCOPE_ASSIGNED => $qb->andWhere($this->assigneeMatchesCaller(qb: $qb, criteria: $criteria)),
			TaskInboxCriteria::SCOPE_POOLED => $qb->andWhere($this->unassigned(qb: $qb))
				->andWhere($this->candidateMembershipPredicate(qb: $qb, criteria: $criteria)),
			TaskInboxCriteria::SCOPE_WATCHED => $qb->andWhere($this->watcherPredicate(qb: $qb, uid: $criteria->uid)),
			// SCOPE_ALL: everything the caller may see; visibility decides.
			default => null,
		};
	}//end applyScope()

	/**
	 * The task's assignee names the caller, by uid or by a reference they hold.
	 *
	 * 🔑 THE RESOLVER DECIDES AUTHORISATION, NOT LISTING. A typed assignee is
	 * stored as `type:id`, so the caller's own identity expands to a small,
	 * fixed set of strings the datastore can match with an IN — the caller's
	 * bare uid (every flow ever authored names people that way), `user:<uid>`,
	 * and `group:<id>` for each group they are in. Resolving a reference per
	 * ROW instead would resolve it a hundred times on one page, which is
	 * exactly what the design forbids.
	 *
	 * 🔴 AN AGENT'S TASK STAYS OUT OF A PERSON'S INBOX. Only `user:` and
	 * `group:` are expanded, so `agent:scribe` matches nothing here — an agent
	 * step must not be answerable by the humans, nor appear to be theirs.
	 *
	 * @param IQueryBuilder     $qb       The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the identity facts.
	 *
	 * @return string The predicate.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md
	 */
	private function assigneeMatchesCaller(IQueryBuilder $qb, TaskInboxCriteria $criteria): string {
		return $qb->expr()->in(
			'assignee',
			$qb->createNamedParameter($criteria->assigneeNames(), IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end assigneeMatchesCaller()

	/**
	 * The visibility half: an administrator sees everything; anyone else
	 * sees a task only through one of the five sanctioned relationships.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the identity facts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyVisibility(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		if ($criteria->isAdmin === false) {
			$qb->andWhere(
				$qb->expr()->orX(
					$this->assigneeMatchesCaller(qb: $qb, criteria: $criteria),
					$qb->expr()->eq('requester', $qb->createNamedParameter($criteria->uid)),
					$this->watcherPredicate(qb: $qb, uid: $criteria->uid),
					$this->candidateMembershipPredicate(qb: $qb, criteria: $criteria)
				)
			);
		}

	}//end applyVisibility()

	/**
	 * The filter half — every filter in the WHERE clause, none in PHP.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the filters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyFilters(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		if ($criteria->states !== []) {
			$qb->andWhere($qb->expr()->in('state', $qb->createNamedParameter($criteria->states, IQueryBuilder::PARAM_STR_ARRAY)));
		}

		$this->applyEqualityFilters(qb: $qb, criteria: $criteria);
		$this->applyFlowFilter(qb: $qb, flowId: $criteria->flowId);

		if ($criteria->overdueAt !== null) {
			$this->applyOverdue(qb: $qb, now: $criteria->overdueAt);
		}

		$this->applyDueWindow(qb: $qb, criteria: $criteria);
		$this->applyTerm(qb: $qb, term: $criteria->term);
	}//end applyFilters()

	/**
	 * The inbox count of `countInbox()`, grouped by the task's flow node and
	 * limited to one organisation.
	 *
	 * The SAME predicates as the inbox (scope, visibility, filters, the
	 * external and blocked exclusions, and `applyOverdue()` for overdue), so
	 * a progress report's number per step is the number of rows the inbox
	 * lists for that flow and node. One grouped query, whatever the number
	 * of tasks.
	 *
	 * @param TaskInboxCriteria $criteria     The inbox read, normally narrowed to one flow.
	 * @param string            $organisation Count only this organisation's tasks.
	 *
	 * @return array<string, int> Task count keyed by node id; nodes without tasks are absent.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function countInboxByNode(TaskInboxCriteria $criteria, string $organisation): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('node_id')
			->selectAlias($qb->func()->count('id'), 'total')
			->from($this->getTableName());
		$this->applyInboxPredicates(qb: $qb, criteria: $criteria);
		$qb->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)));
		$qb->groupBy('node_id');

		return $this->countsByColumn(qb: $qb, column: 'node_id');
	}//end countInboxByNode()

	/**
	 * The inbox count of `countInbox()`, grouped by the flow whose run raised
	 * the task, for a set of flows and one organisation.
	 *
	 * @param TaskInboxCriteria  $criteria     The inbox read (its flow filter unset).
	 * @param array<int, string> $flowIds      The flows to count.
	 * @param string             $organisation Count only this organisation's tasks.
	 *
	 * @return array<string, int> Task count keyed by flow id; flows without tasks are absent.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-all-flows-can-be-compared-on-one-list
	 */
	#[\Override]
	public function countInboxByFlow(TaskInboxCriteria $criteria, array $flowIds, string $organisation): array {
		if ($flowIds === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('progressrun.flow_id')
			->selectAlias($qb->func()->count('task.id'), 'total')
			->from($this->getTableName(), 'task')
			->innerJoin('task', self::RUNS_TABLE, 'progressrun', $qb->expr()->eq('progressrun.uuid', 'task.run_uuid'));
		$this->applyInboxPredicates(qb: $qb, criteria: $criteria);
		$qb->andWhere($qb->expr()->in('progressrun.flow_id', $qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)));
		$qb->andWhere($qb->expr()->eq('task.organisation', $qb->createNamedParameter($organisation)));
		$qb->groupBy('progressrun.flow_id');

		return $this->countsByColumn(qb: $qb, column: 'flow_id');
	}//end countInboxByFlow()

	/**
	 * Per node of one flow: how many tasks were finished inside the window and
	 * how long they took on average, from creation to completion.
	 *
	 * Reads two timestamps per finished task of the window, no content.
	 *
	 * @param string        $flowId The flow.
	 * @param FlowRunWindow $window Count only this organisation's tasks completed in this window.
	 *
	 * @return array<string, array{done: int, averageSeconds: float|null}> Keyed by node id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function finishedByNodeInWindow(string $flowId, FlowRunWindow $window): array {

		$qb = $this->db->getQueryBuilder();
		$qb->select('node_id', 'created', 'completed_at')
			->from($this->getTableName())
			->where($qb->expr()->eq('is_terminal', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($window->organisation)))
			->andWhere($qb->expr()->gte('completed_at', $qb->createNamedParameter($window->from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->lte('completed_at', $qb->createNamedParameter($window->to, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
		$this->applyFlowFilter(qb: $qb, flowId: $flowId);

		return $this->averagedFinished(totals: $this->finishedTotals(qb: $qb));
	}//end finishedByNodeInWindow()

	/**
	 * The finished-task totals per node of a query's rows.
	 *
	 * @param IQueryBuilder $qb The query of finished tasks.
	 *
	 * @return array The totals, as addFinished() keeps them.
	 */
	private function finishedTotals(IQueryBuilder $qb): array {
		$totals = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$this->addFinished(totals: $totals, row: $row);
		}

		$result->closeCursor();

		return $totals;
	}//end finishedTotals()

	/**
	 * Add one finished task to its node's running totals.
	 *
	 * @param array<string, array{done: int, timed: int, seconds: int}> $totals The totals so far.
	 * @param array<string, mixed>                                      $row    The row.
	 *
	 * @return void
	 */
	private function addFinished(array &$totals, array $row): void {
		$node = (string)($row['node_id'] ?? '');
		if (isset($totals[$node]) === false) {
			$totals[$node] = ['done' => 0, 'timed' => 0, 'seconds' => 0];
		}

		$totals[$node]['done']++;
		$created = $this->storedMoment(value: $row['created'] ?? null);
		$completed = $this->storedMoment(value: $row['completed_at'] ?? null);
		if ($created === null || $completed === null) {
			return;
		}

		$totals[$node]['timed']++;
		$totals[$node]['seconds'] += max(0, $completed->getTimestamp() - $created->getTimestamp());
	}//end addFinished()

	/**
	 * Running totals to counts and averages; a node without a timed task has no average.
	 *
	 * @param array<string, array{done: int, timed: int, seconds: int}> $totals The totals.
	 *
	 * @return array<string, array{done: int, averageSeconds: float|null}> Keyed by node id.
	 */
	private function averagedFinished(array $totals): array {
		$finished = [];
		foreach ($totals as $node => $total) {
			$average = null;
			if ($total['timed'] > 0) {
				$average = (float)($total['seconds'] / $total['timed']);
			}

			$finished[$node] = ['done' => $total['done'], 'averageSeconds' => $average];
		}

		return $finished;
	}//end averagedFinished()

	/**
	 * Run a grouped count query into counts keyed by one column.
	 *
	 * @param IQueryBuilder $qb     A query selecting the column and `total`.
	 * @param string        $column The grouping column as the row names it.
	 *
	 * @return array<string, int> The counts.
	 */
	private function countsByColumn(IQueryBuilder $qb, string $column): array {
		$counts = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$counts[(string)($row[$column] ?? '')] = (int)$row['total'];
		}

		$result->closeCursor();

		return $counts;
	}//end countsByColumn()

	/**
	 * Restrict to the tasks the runs of one flow raised.
	 *
	 * A task knows its run, a run knows its flow: the predicate reads the run
	 * table through a subquery on `run_uuid` (index `or_tasks_run`), so the
	 * selected columns stay the task's own.
	 *
	 * @param IQueryBuilder $qb     The query under construction.
	 * @param string|null   $flowId The flow uuid, or null for no restriction.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-person-sees-the-report-on-the-flow
	 */
	private function applyFlowFilter(IQueryBuilder $qb, ?string $flowId): void {
		if ($flowId === null) {
			return;
		}

		$runs = $this->db->getQueryBuilder();
		$runs->select('flowrun.uuid')
			->from(self::RUNS_TABLE, 'flowrun')
			->where($runs->expr()->eq('flowrun.flow_id', $qb->createNamedParameter($flowId)));

		$qb->andWhere($qb->expr()->in('run_uuid', $qb->createFunction($runs->getSQL())));
	}//end applyFlowFilter()

	/**
	 * The text filter: every word of the term in the title or the description,
	 * case insensitively, in the WHERE clause like every other filter.
	 *
	 * Word by word, so "terugbellen jansen" finds "Terugbellen mevrouw Jansen".
	 * Accents fold where the column's collation folds them (MariaDB and MySQL
	 * by default); the shared folding helper of `search-accent-insensitive`
	 * takes over here once it exists.
	 *
	 * @param IQueryBuilder $qb   The query under construction.
	 * @param string|null   $term The term, or null for none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-1.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	private function applyTerm(IQueryBuilder $qb, ?string $term): void {
		foreach (self::termWords(term: $term) as $word) {
			$pattern = '%' . $this->db->escapeLikeParameter($word) . '%';
			$qb->andWhere(
				$qb->expr()->orX(
					$qb->expr()->iLike('title', $qb->createNamedParameter($pattern)),
					$qb->expr()->iLike('description', $qb->createNamedParameter($pattern))
				)
			);
		}
	}//end applyTerm()

	/**
	 * The distinct words of a term, at most MAX_TERM_WORDS of them.
	 *
	 * @param string|null $term The term.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-1.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public static function termWords(?string $term): array {
		$words = preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY);
		if ($words === false) {
			return [];
		}

		$unique = array_values(array_unique(array_map(static fn (string $word): string => mb_strtolower($word), $words)));

		return array_slice($unique, 0, self::MAX_TERM_WORDS);
	}//end termWords()

	/**
	 * One `column = :value` predicate per set equality filter, in EQUALITY_FILTERS order.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the filters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyEqualityFilters(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		foreach (self::EQUALITY_FILTERS as $property => [$column, $type]) {
			$value = $criteria->$property;
			if ($value === null) {
				continue;
			}

			$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)));
		}
	}//end applyEqualityFilters()

	/**
	 * Derived overdue as a predicate: the SAME comparison
	 * TaskTemporalProjection makes — effective deadline (due_at, else
	 * expires_at) strictly before the given instant — with the clock handed
	 * in from that one class. COALESCE(NULL, NULL) < x is NULL, so
	 * deadline-less tasks fall out without a separate null check.
	 *
	 * Its own method because two readers need it: the inbox filter and the
	 * instance-wide overdue count behind the `openregister_tasks_overdue_total`
	 * gauge. Written twice it would be two definitions of overdue, which is
	 * exactly what this class's one derivation exists to prevent.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param DateTime      $now The clock instant to compare against.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
	 */
	private function applyOverdue(IQueryBuilder $qb, DateTime $now): void {
		$qb->andWhere(
			$qb->createFunction(
				sprintf(
					'COALESCE(%s, %s) < %s',
					$this->quote(identifier: 'due_at'),
					$this->quote(identifier: 'expires_at'),
					$qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)
				)
			)
		);
	}//end applyOverdue()

	/**
	 * How many OPEN tasks are overdue, instance-wide.
	 *
	 * No visibility predicate on purpose: this is the operator's gauge, not
	 * an inbox, and a scrape has no user. Openness is `is_terminal = false`,
	 * the materialised column Task::TERMINAL_STATES is written into, so a
	 * completed, terminated or disabled task is never counted however long
	 * its deadline has been past.
	 *
	 * @param DateTime $now The clock instant, from TaskTemporalProjection::now().
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
	 */
	#[\Override]
	public function countOverdueOpen(DateTime $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'total')->from($this->getTableName());
		$qb->andWhere($qb->expr()->eq('is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$this->applyOverdue(qb: $qb, now: $now);

		return $this->totalOf(qb: $qb);
	}//end countOverdueOpen()

	/**
	 * How many OPEN tasks each flow has, instance-wide, optionally only the overdue ones.
	 *
	 * The per-flow companion of `countOverdueOpen()`: no visibility predicate,
	 * openness is `is_terminal = false`, overdue is `applyOverdue()`. The flow
	 * is the one whose run raised the task; a task no run raised is in no flow.
	 *
	 * @param DateTime|null $overdueAt Only tasks overdue at this instant, or null for every open task.
	 *
	 * @return array<string, int> Open task count keyed by flow id, the largest first.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-operators-can-chart-open-and-overdue-work-per-flow
	 */
	#[\Override]
	public function countOpenByFlow(?DateTime $overdueAt): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('progressrun.flow_id')
			->selectAlias($qb->func()->count('task.id'), 'total')
			->from($this->getTableName(), 'task')
			->innerJoin('task', self::RUNS_TABLE, 'progressrun', $qb->expr()->eq('progressrun.uuid', 'task.run_uuid'))
			->where($qb->expr()->eq('task.is_terminal', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		if ($overdueAt !== null) {
			$this->applyOverdue(qb: $qb, now: $overdueAt);
		}

		$qb->groupBy('progressrun.flow_id');

		$counts = $this->countsByColumn(qb: $qb, column: 'flow_id');
		arsort($counts);

		return $counts;
	}//end countOpenByFlow()

	/**
	 * A due WINDOW, over the same effective deadline the overdue filter and
	 * the projection use.
	 *
	 * `overdueAt` cannot express one: it is open-ended in the past by
	 * design, and "due this week" needs both ends. The COALESCE is shared on
	 * purpose, so a deadline-less task falls out of a window exactly as it
	 * falls out of overdue, with no separate null check to keep in step.
	 *
	 * Its own method rather than two more branches in `applyFilters()`,
	 * which phpmd measured at NPath 256 against a threshold of 200 once they
	 * were inlined. The rule is right: that method is a filter funnel and
	 * every added branch doubles its paths.
	 *
	 * @param IQueryBuilder     $qb       The query being built.
	 * @param TaskInboxCriteria $criteria The inbox criteria.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyDueWindow(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		foreach (
			[
				['value' => $criteria->dueAfter, 'operator' => '>='],
				['value' => $criteria->dueBefore, 'operator' => '<'],
			] as $bound
		) {
			if ($bound['value'] === null) {
				continue;
			}

			$qb->andWhere($this->dueBound(qb: $qb, bound: $bound));
		}
	}//end applyDueWindow()

	/**
	 * One bound of the due window, on the due date or else the expiry.
	 *
	 * @param IQueryBuilder                                         $qb    The query under construction.
	 * @param array{value: \DateTimeInterface, operator: string} $bound The bound.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryFunction The predicate.
	 */
	private function dueBound(IQueryBuilder $qb, array $bound): \OCP\DB\QueryBuilder\IQueryFunction {
		return $qb->createFunction(
			sprintf(
				'COALESCE(%s, %s) %s %s',
				$this->quote(identifier: 'due_at'),
				$this->quote(identifier: 'expires_at'),
				$bound['operator'],
				$qb->createNamedParameter($bound['value'], IQueryBuilder::PARAM_DATETIME_MUTABLE)
			)
		);
	}//end dueBound()

	/**
	 * The caller is in the task's candidate pool (by uid or by group).
	 *
	 * An EXISTS over the candidate INDEX table — the reason that table
	 * exists — so pooled visibility is an index hit, not a JSON scan.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries the uid and group ids.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryFunction The EXISTS predicate.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function candidateMembershipPredicate(IQueryBuilder $qb, TaskInboxCriteria $criteria): \OCP\DB\QueryBuilder\IQueryFunction {
		// Parameters are created on the OUTER builder so the correlated
		// subquery shares its parameter bag; the SQL shape itself lives in
		// candidateMembershipSql() where a test can read it.
		$groups = null;
		if ($criteria->groupIds !== []) {
			$groups = (string)$qb->createNamedParameter($criteria->groupIds, IQueryBuilder::PARAM_STR_ARRAY);
		}

		return $qb->createFunction(
			$this->candidateMembershipSql(
				uidPlaceholder: (string)$qb->createNamedParameter($criteria->uid),
				groupsPlaceholder: $groups
			)
		);
	}//end candidateMembershipPredicate()

	/**
	 * The caller is on the task's watcher list.
	 *
	 * A LIKE over the JSON column cast to text (see watchersAsText()):
	 * watchers confer READ visibility only and
	 * are not the inbox's hot path, so the readable record is authoritative
	 * here rather than an index table.
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param string $uid The caller.
	 *
	 * @return string The LIKE predicate.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-performer-model-spans-people-groups-agents-and-workers
	 */
	private function watcherPredicate(IQueryBuilder $qb, string $uid): string {
		$needle = '%"' . $this->db->escapeLikeParameter($uid) . '"%';

		return (string)$qb->createFunction(
			sprintf('%s LIKE %s', $this->watchersAsText(), $qb->createNamedParameter($needle))
		);
	}//end watcherPredicate()

	/**
	 * Sorting, in the datastore.
	 *
	 * Priority is a vocabulary, not an alphabet, so it sorts through a CASE
	 * expression rather than lexically (which would put `urgent` last).
	 *
	 * @param IQueryBuilder $qb The query under construction.
	 * @param TaskInboxCriteria $criteria Carries sort field and direction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function applyInboxOrder(IQueryBuilder $qb, TaskInboxCriteria $criteria): void {
		$direction = 'ASC';
		if ($criteria->sortDescending === true) {
			$direction = 'DESC';
		}

		// Open work first: a finished task sorts after every open one.
		$order = 'orderBy';
		if ($criteria->openFirst === true) {
			$qb->orderBy('is_terminal', 'ASC');
			$order = 'addOrderBy';
		}

		$qb->$order($this->inboxSortColumn(qb: $qb, sort: $criteria->sort), $direction);

		// A stable tiebreak so pagination never shows a row twice.
		$qb->addOrderBy('id', 'ASC');
	}//end applyInboxOrder()

	/**
	 * What the inbox sorts on: the priority rank, the creation date, or (by default) the due date.
	 *
	 * @param IQueryBuilder $qb   The query under construction.
	 * @param string        $sort The requested sort field.
	 *
	 * @return string|\OCP\DB\QueryBuilder\IQueryFunction The column or expression.
	 */
	private function inboxSortColumn(IQueryBuilder $qb, string $sort): string|\OCP\DB\QueryBuilder\IQueryFunction {
		return match ($sort) {
			TaskInboxCriteria::SORT_PRIORITY => $qb->createFunction(
				sprintf(
					"CASE %s WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END",
					$this->quote(identifier: 'priority')
				)
			),
			TaskInboxCriteria::SORT_CREATED => 'created',
			default => 'due_at',
		};
	}//end inboxSortColumn()
}//end class
