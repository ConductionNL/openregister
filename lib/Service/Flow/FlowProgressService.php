<?php

/**
 * How a flow's work is going: runs, durations and per-step task counts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;

/**
 * Adds up what the run, step and task tables already store; stores nothing.
 *
 * Every number is a grouped aggregate over an indexed path inside the window,
 * so the number of queries per call is fixed whatever the number of runs.
 * Counts and durations only: no titles, assignees or subjects.
 *
 * Task counts use the inbox's own predicates as an administrator reading
 * `scope=all` would, narrowed to the flow, the node and the organisation, so
 * a step's overdue count is the number of rows its `tasksHref` lists.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */
class FlowProgressService {

	/**
	 * Node types that raise tasks for a person.
	 *
	 * @var array<int, string>
	 */
	private const HUMAN_NODE_TYPES = ['openregister.user-task', 'openregister.portal-task'];

	/**
	 * The task inbox route a step's counts link to.
	 *
	 * @var string
	 */
	private const TASKS_ROUTE = '/api/flow-tasks';

	/**
	 * The inbox reads task counts use.
	 *
	 * @var FlowProgressTaskReads
	 */
	private readonly FlowProgressTaskReads $taskReads;

	/**
	 * Constructor.
	 *
	 * @param FlowProgressSources    $sources  The run, step and task mappers.
	 * @param TaskTemporalProjection $temporal The one clock overdue is read against.
	 */
	public function __construct(
		private readonly FlowProgressSources $sources,
		private readonly TaskTemporalProjection $temporal,
	) {
		$this->taskReads = new FlowProgressTaskReads();
	}//end __construct()

	/**
	 * The progress of one flow over a window.
	 *
	 * @param Flow               $flow   The flow, already read with the caller's access.
	 * @param FlowProgressPeriod $period The window counted over.
	 *
	 * @return array<string, mixed> The runs, the run duration and one row per step.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function forFlow(Flow $flow, FlowProgressPeriod $period): array {
		$flowId = (string)$flow->getUuid();
		[$from, $to] = [$period->from, $period->to];

		$organisation = (string)$flow->getOrganisation();
		$window   = $this->window(organisation: $organisation, period: $period);
		$byStatus = ($this->sources->runs->countByStatusInWindow(flowIds: [$flowId], window: $window)[$flowId] ?? []);
		$counts = $this->stepCounts(flow: $flow, period: $period);

		return [
			'flow' => $flowId,
			'window' => ['from' => $from->format(DateTime::ATOM), 'to' => $to->format(DateTime::ATOM)],
			'runs' => ['total' => array_sum($byStatus), 'byStatus' => $byStatus],
			'duration' => $this->runDuration(flow: $flow, period: $period),
			'steps' => $this->stepRows(flow: $flow, counts: $counts),
		];
	}//end forFlow()

	/**
	 * The per-node aggregates of one flow: open and overdue tasks, finished tasks and step executions.
	 *
	 * @param Flow               $flow   The flow.
	 * @param FlowProgressPeriod $period The window counted over.
	 *
	 * @return array<string, array<string, mixed>> The open, overdue, finished and executions aggregates.
	 */
	private function stepCounts(Flow $flow, FlowProgressPeriod $period): array {
		$flowId = (string)$flow->getUuid();
		$organisation = (string)$flow->getOrganisation();
		$now = $this->temporal->now();
		$tasks = $this->sources->tasks;
		$window = $this->window(organisation: $organisation, period: $period);

		return [
			'open' => $tasks->countInboxByNode(criteria: $this->taskReads->openTasks(flowId: $flowId, overdueAt: null), organisation: $organisation),
			'overdue' => $tasks->countInboxByNode(criteria: $this->taskReads->openTasks(flowId: $flowId, overdueAt: $now), organisation: $organisation),
			'finished' => $tasks->finishedByNodeInWindow(flowId: $flowId, window: $window),
			'executions' => $this->sources->steps->aggregatesByNode(flowId: $flowId, window: $window),
		];
	}//end stepCounts()

	/**
	 * Per-flow totals for a page of flows: runs by status, open and overdue tasks.
	 *
	 * @param array<int, Flow>   $flows  The flows, already listed with the caller's access.
	 * @param FlowProgressPeriod $period The window counted over.
	 *
	 * @return array<int, array<string, mixed>> One entry per flow, in the given order.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-all-flows-can-be-compared-on-one-list
	 */
	public function forFlows(array $flows, FlowProgressPeriod $period): array {
		if ($flows === []) {
			return [];
		}

		$flowIds = array_map(static fn (Flow $flow): string => (string)$flow->getUuid(), $flows);
		$organisation = (string)$flows[0]->getOrganisation();
		$byStatus = $this->sources->runs->countByStatusInWindow(flowIds: $flowIds, window: $this->window(organisation: $organisation, period: $period));
		$totals = ['byStatus' => $byStatus];
		$totals += $this->taskTotals(flowIds: $flowIds, organisation: $organisation);

		$rows = [];
		foreach ($flows as $flow) {
			$rows[] = $this->flowRow(flow: $flow, totals: $totals);
		}

		return $rows;
	}//end forFlows()

	/**
	 * Open and overdue task counts per flow, for a page of flows.
	 *
	 * @param array<int, string> $flowIds      The flows' uuids.
	 * @param string             $organisation The organisation counted in.
	 *
	 * @return array{open: array<string, int>, overdue: array<string, int>} The counts by flow uuid.
	 */
	private function taskTotals(array $flowIds, string $organisation): array {
		$tasks = $this->sources->tasks;
		$openCriteria = $this->taskReads->openTasks(flowId: null, overdueAt: null);
		$open = $tasks->countInboxByFlow(criteria: $openCriteria, flowIds: $flowIds, organisation: $organisation);
		$overdueCriteria = $this->taskReads->openTasks(flowId: null, overdueAt: $this->temporal->now());
		$overdue = $tasks->countInboxByFlow(criteria: $overdueCriteria, flowIds: $flowIds, organisation: $organisation);

		return ['open' => $open, 'overdue' => $overdue];
	}//end taskTotals()

	/**
	 * One flow's entry on the comparison list.
	 *
	 * @param Flow                               $flow   The flow.
	 * @param array<string, array<string, mixed>> $totals Runs by status, open and overdue tasks, each by flow uuid.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function flowRow(Flow $flow, array $totals): array {
		$flowId = (string)$flow->getUuid();
		$statuses = ($totals['byStatus'][$flowId] ?? []);

		return [
			'flow' => $flowId,
			'name' => (string)$flow->getName(),
			'runs' => ['total' => array_sum($statuses), 'byStatus' => $statuses],
			'tasks' => ['open' => ($totals['open'][$flowId] ?? 0), 'overdue' => ($totals['overdue'][$flowId] ?? 0)],
		];
	}//end flowRow()

	/**
	 * The average duration of the window's completed runs, from creation to
	 * the last step's finish. A completed run without step rows (pruned by
	 * retention) is counted as unknown, never averaged as zero.
	 *
	 * @param Flow               $flow   The flow.
	 * @param FlowProgressPeriod $period The window counted over.
	 *
	 * @return array{averageSeconds: float|null, measured: int, durationUnknown: int}
	 */
	private function runDuration(Flow $flow, FlowProgressPeriod $period): array {
		$flowId = (string)$flow->getUuid();
		$window = $this->window(organisation: (string)$flow->getOrganisation(), period: $period);
		$starts = $this->sources->runs->completedRunStartsInWindow(flowId: $flowId, window: $window);
		$finishes = $this->sources->steps->lastFinishedByRun(flowId: $flowId, window: $window);

		return $this->durationTally(starts: $starts, finishes: $finishes);
	}//end runDuration()

	/**
	 * Average the measurable runs; count the runs whose finish is unknown.
	 *
	 * @param array<string, \DateTimeInterface> $starts   Each completed run's creation, by run uuid.
	 * @param array<string, \DateTimeInterface> $finishes Each run's last step finish, by run uuid.
	 *
	 * @return array{averageSeconds: float|null, measured: int, durationUnknown: int}
	 */
	private function durationTally(array $starts, array $finishes): array {
		$seconds = 0;
		$measured = 0;
		$unknown = 0;
		foreach ($starts as $runUuid => $created) {
			if (isset($finishes[$runUuid]) === false) {
				$unknown++;
				continue;
			}

			$measured++;
			$seconds += max(0, $finishes[$runUuid]->getTimestamp() - $created->getTimestamp());
		}

		return ['averageSeconds' => $this->average(seconds: $seconds, measured: $measured), 'measured' => $measured, 'durationUnknown' => $unknown];
	}//end durationTally()

	/**
	 * The average in seconds, or null when nothing was measured.
	 *
	 * @param int $seconds  The summed seconds.
	 * @param int $measured The number of runs measured.
	 *
	 * @return float|null The average.
	 */
	private function average(int $seconds, int $measured): ?float {
		if ($measured === 0) {
			return null;
		}

		return (float)($seconds / $measured);
	}//end average()

	/**
	 * One row per step: the flow's nodes in definition order, then any node
	 * that has numbers but is no longer in the definition.
	 *
	 * @param Flow                               $flow   The flow.
	 * @param array<string, array<string, mixed>> $counts The open, overdue, finished and executions aggregates.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function stepRows(Flow $flow, array $counts): array {
		$nodes = $this->withUndefinedNodes(nodes: $this->definedNodes(flow: $flow), counts: $counts);

		$rows = [];
		foreach ($nodes as $nodeId => $node) {
			$node['id'] = (string)$nodeId;
			$rows[] = $this->stepRow(node: $node, counts: $counts) + $this->stepLinks(flowId: (string)$flow->getUuid(), nodeId: $node['id']);
		}

		return $rows;
	}//end stepRows()

	/**
	 * Add, after the defined nodes, every node that has numbers but is no longer in the definition.
	 *
	 * @param array<string, array{name: string, type: string|null}> $nodes  The defined nodes, by id.
	 * @param array<string, array<string, mixed>>                   $counts The aggregates.
	 *
	 * @return array<string, array{name: string, type: string|null}> The nodes, by id.
	 */
	private function withUndefinedNodes(array $nodes, array $counts): array {
		foreach ($counts as $aggregate) {
			foreach (array_keys($aggregate) as $nodeId) {
				$nodeId = (string)$nodeId;
				if ($nodeId !== '' && isset($nodes[$nodeId]) === false) {
					$nodes[$nodeId] = ['name' => $nodeId, 'type' => null];
				}
			}
		}

		return $nodes;
	}//end withUndefinedNodes()

	/**
	 * The flow definition's nodes, by id, with their display name and type.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array<string, array{name: string, type: string|null}>
	 */
	private function definedNodes(Flow $flow): array {
		$nodes = [];
		foreach (($flow->getNodes() ?? []) as $node) {
			if (is_array($node) === false || trim((string)($node['id'] ?? '')) === '') {
				continue;
			}

			$nodes[(string)$node['id']] = ['name' => $this->nodeName(node: $node), 'type' => $this->nodeType(node: $node)];
		}

		return $nodes;
	}//end definedNodes()

	/**
	 * A node's display name: its label, else its name, else its id.
	 *
	 * @param array<string, mixed> $node The node definition.
	 *
	 * @return string The name.
	 */
	private function nodeName(array $node): string {
		$name = trim((string)($node['label'] ?? ($node['name'] ?? '')));
		if ($name === '') {
			return (string)$node['id'];
		}

		return $name;
	}//end nodeName()

	/**
	 * A node's type, when the definition gives one as a string.
	 *
	 * @param array<string, mixed> $node The node definition.
	 *
	 * @return string|null The type.
	 */
	private function nodeType(array $node): ?string {
		if (is_string($node['type'] ?? null) === true) {
			return $node['type'];
		}

		return null;
	}//end nodeType()

	/**
	 * One step's numbers; {@see stepLinks()} adds the inbox links behind its task counts.
	 *
	 * @param array{id: string, name: string, type: ?string} $node   The node's id, display name and type.
	 * @param array<string, array<string, mixed>>            $counts The aggregates.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function stepRow(array $node, array $counts): array {
		$nodeId = $node['id'];
		$tasks = $this->taskNumbers(nodeId: $nodeId, counts: $counts);
		$kind = $this->stepKind(type: $node['type'], hasTasks: $tasks['open'] > 0 || $tasks['done'] > 0);

		return [
			'nodeId' => $nodeId,
			'name' => $node['name'],
			'type' => $node['type'],
			'kind' => $kind,
		] + $tasks + $this->executionNumbers(nodeId: $nodeId, counts: $counts);
	}//end stepRow()

	/**
	 * Whether a step is done by a person or runs on its own: a human node type,
	 * or any task raised at the node, makes it human.
	 *
	 * @param string|null $type     The node type.
	 * @param bool        $hasTasks Whether the node has open or done tasks.
	 *
	 * @return string `human` or `automatic`.
	 */
	private function stepKind(?string $type, bool $hasTasks): string {
		if ($hasTasks === true || in_array($type, self::HUMAN_NODE_TYPES, true) === true) {
			return 'human';
		}

		return 'automatic';
	}//end stepKind()

	/**
	 * One step's task numbers: open, done, overdue and the average task time.
	 *
	 * @param string                              $nodeId The node.
	 * @param array<string, array<string, mixed>> $counts The aggregates.
	 *
	 * @return array{open: int, done: int, overdue: int, averageTaskSeconds: mixed} The numbers.
	 */
	private function taskNumbers(string $nodeId, array $counts): array {
		$finished = ($counts['finished'][$nodeId] ?? ['done' => 0, 'averageSeconds' => null]);

		return [
			'open' => (int)($counts['open'][$nodeId] ?? 0),
			'done' => (int)$finished['done'],
			'overdue' => (int)($counts['overdue'][$nodeId] ?? 0),
			'averageTaskSeconds' => $finished['averageSeconds'],
		];
	}//end taskNumbers()

	/**
	 * One step's execution numbers: executions, failures and the average duration.
	 *
	 * @param string                              $nodeId The node.
	 * @param array<string, array<string, mixed>> $counts The aggregates.
	 *
	 * @return array{executions: int, failed: int, averageDurationMs: mixed} The numbers.
	 */
	private function executionNumbers(string $nodeId, array $counts): array {
		$executions = ($counts['executions'][$nodeId] ?? ['executions' => 0, 'failed' => 0, 'averageMs' => null]);

		return [
			'executions' => (int)$executions['executions'],
			'failed' => (int)$executions['failed'],
			'averageDurationMs' => $executions['averageMs'],
		];
	}//end executionNumbers()

	/**
	 * The task inbox links behind one step's overdue, open and done counts.
	 *
	 * @param string $flowId The flow.
	 * @param string $nodeId The node.
	 *
	 * @return array{tasksHref: string, openTasksHref: string, doneTasksHref: string} The links.
	 */
	private function stepLinks(string $flowId, string $nodeId): array {
		$step = ['scope' => TaskInboxCriteria::SCOPE_ALL, 'flow' => $flowId, 'node' => $nodeId];

		return [
			'tasksHref' => $this->tasksHref(query: array_merge($step, ['overdue' => 'true', 'isTerminal' => 'false'])),
			'openTasksHref' => $this->tasksHref(query: array_merge($step, ['isTerminal' => 'false'])),
			'doneTasksHref' => $this->tasksHref(query: array_merge($step, ['isTerminal' => 'true'])),
		];
	}//end stepLinks()

	/**
	 * The task inbox link for one step's tasks.
	 *
	 * @param array<string, string> $query The inbox scope, flow, node and filters.
	 *
	 * @return string The link, relative to the app's base.
	 */
	private function tasksHref(array $query): string {
		return self::TASKS_ROUTE . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
	}//end tasksHref()

	/**
	 * The organisation's window the run, step and task mappers count over.
	 *
	 * @param string             $organisation The organisation counted in.
	 * @param FlowProgressPeriod $period       The window counted over.
	 *
	 * @return FlowRunWindow The window.
	 */
	private function window(string $organisation, FlowProgressPeriod $period): FlowRunWindow {
		return new FlowRunWindow(organisation: $organisation, span: [$period->from, $period->to]);
	}//end window()
}//end class
