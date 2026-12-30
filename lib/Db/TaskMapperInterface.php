<?php

/**
 * OpenRegister TaskMapperInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\Entity;

/**
 * The task store callers type against, so they do not depend on TaskMapper itself.
 *
 * TaskMapper had more than ten dependants; this interface keeps the number of
 * files that name the class within the hub bound (HubClassesAreReachedThroughInterfacesTest).
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
interface TaskMapperInterface {
	/**
	 * Delete a task row.
	 *
	 * @param Entity $entity The task.
	 *
	 * @return Entity The deleted task.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Insert, stamping `created`.
	 *
	 * @param Entity $entity The task to insert.
	 *
	 * @return Task The inserted task, with its id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	public function insert(Entity $entity): Task;

	/**
	 * Update, stamping `updated`.
	 *
	 * @param Entity $entity The task to update.
	 *
	 * @return Task The updated task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	public function update(Entity $entity): Task;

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
	public function findDueTimeouts(\DateTimeInterface $now, int $limit): array;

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
	public function findBySequence(string $sequenceUuid): array;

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
	public function findByUuid(string $uuid): Task;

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
	public function findByKey(string $key): array;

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
	public function findByObjectUuid(string $objectUuid): array;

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
	public function updateIfOpen(Task $task): bool;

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
	public function watchersAsText(): string;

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
	public function candidateMembershipSql(string $uidPlaceholder, ?string $groupsPlaceholder): string;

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
	public function claim(int $taskId, string $uid): bool;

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
	public function findOpenByRunUuid(string $runUuid): array;

	/**
	 * The open tasks of one kind, oldest first, at most `$limit` of them.
	 *
	 * @param string $kind  The kind, as the creator named it.
	 * @param int    $limit The most tasks to return; floored at one.
	 *
	 * @return array<int, Task> The open tasks, ascending by id.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-open-tasks-of-one-kind-can-be-listed-outside-an-inbox
	 */
	public function findOpenByKind(string $kind, int $limit): array;

	/**
	 * Reopen a task whose outcome is expired, only when it still is.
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
	public function reopenIfExpired(Task $task): bool;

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
	public function findOpenAssignedTo(string $uid, int $afterId, int $limit): array;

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
	public function countOpenAssigned(array $uids): array;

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
	public function latestAssignedAt(array $uids): array;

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
	public function findInbox(TaskInboxCriteria $criteria, ListQuery $page = new ListQuery(limit: 25, offset: 0)): array;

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
	public function countInbox(TaskInboxCriteria $criteria): int;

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
	public function findOpenExternalForParty(string $partyReference, ListQuery $page = new ListQuery(limit: 25, offset: 0)): array;

	/**
	 * The total behind {@see findOpenExternalForParty()}, over the SAME predicates.
	 *
	 * @param string $partyReference The stored party reference.
	 *
	 * @return int The total.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	public function countOpenExternalForParty(string $partyReference): int;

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
	public function countInboxByNode(TaskInboxCriteria $criteria, string $organisation): array;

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
	public function countInboxByFlow(TaskInboxCriteria $criteria, array $flowIds, string $organisation): array;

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
	public function finishedByNodeInWindow(string $flowId, FlowRunWindow $window): array;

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
	public function countOverdueOpen(DateTime $now): int;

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
	public function countOpenByFlow(?DateTime $overdueAt): array;
}//end interface
