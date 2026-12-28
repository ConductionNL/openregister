<?php

/**
 * Terminates the task of a user-task node whose place a branch decision cleared.
 *
 * The Petri net does not raise an event saying "this place will never be
 * marked". What happens instead is concrete and observable: a routing node
 * fires, {@see FlowTokenRouter::keepOnlyTakenExits()} withdraws the tokens
 * from the exits it did not take, and a node standing on one of those places
 * will not fire from it. If that node had already asked a person for
 * something (its resume slot holds a task uuid), the answer can no longer be
 * used, and a task nobody can use must not sit in an inbox as actionable
 * work: somebody WILL do it (design D-7).
 *
 * So the engine reports the pruned places here after every pruning, and this
 * class does the one thing it knows how to do: find the user-task slots on
 * those places, terminate their tasks with a reason naming the branch, and
 * clear the slot so a later re-entry (a loop) asks afresh instead of reading
 * a terminated task as an answer.
 *
 * The task service is resolved lazily through the container, as
 * {@see FlowRunVersionPin} does, so the engine remains constructible in a
 * unit test without the task layer, and a task-layer failure can never make a
 * hop fail: propagation errors are logged, and the run-terminality propagation
 * ({@see \OCA\OpenRegister\Listener\TaskRunTerminalListener}) is the backstop
 * for whatever this misses.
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
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Branch-mootness propagation onto user tasks.
 */
class FlowTaskMootness {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazily resolves the task service.
	 * @param LoggerInterface $logger Diagnostics.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * A routing decision withdrew tokens from these places.
	 *
	 * Reads the run's resume state out of the context (it travels as an
	 * object, so the forget below is visible to the walk that continues) and
	 * terminates the task of every user-task node whose input place, or one
	 * of whose join places, was just cleared.
	 *
	 * @param array<string, mixed> $context The run context, carrying the resume state.
	 * @param PlacesPruning $pruning The place names the pruning cleared and the transition whose exit decision did it.
	 *
	 * @return int How many tasks were terminated.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	public function placesPruned(array $context, PlacesPruning $pruning): int {
		$state = ($context[FlowResumeState::CONTEXT_KEY] ?? null);
		if ($state instanceof FlowResumeState === false || $pruning->places === []) {
			return 0;
		}

		$run = new FlowPruningRun(state: $state, runUuid: $this->runUuidOf(context: $context), byTransition: $pruning->byTransition);

		return $this->pruned(run: $run, places: $pruning->places);
	}//end placesPruned()

	/**
	 * The run uuid a context carries, empty when it carries none.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string The run uuid, or ''.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function runUuidOf(array $context): string {
		return trim((string)($context[FlowRunContextInterface::CONTEXT_RUN] ?? ($context['runUuid'] ?? '')));
	}//end runUuidOf()

	/**
	 * Terminate the task of every slotted node that stands on a cleared place, forgetting its slot.
	 *
	 * @param FlowPruningRun     $run    The pruning pass.
	 * @param array<int, string> $places The cleared places.
	 *
	 * @return integer How many tasks were terminated.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function pruned(FlowPruningRun $run, array $places): int {
		$terminated = 0;
		foreach ($run->state->all() as $nodeId => $slot) {
			$taskUuid = trim((string)($slot[FlowTaskNodeBridgeInterface::SLOT_TASK_UUID] ?? ''));
			if ($taskUuid === '' || $this->standsOn(nodeId: $nodeId, places: $places) === false) {
				continue;
			}

			if ($this->terminate(run: $run, nodeId: $nodeId) === true) {
				$run->state->forget(nodeId: $nodeId);
				$terminated++;
			}
		}

		return $terminated;
	}//end pruned()

	/**
	 * The task uuid a node's slot points at, empty when none.
	 *
	 * @param FlowPruningRun $run    The pruning pass.
	 * @param string         $nodeId The node.
	 *
	 * @return string The task uuid, or ''.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function taskUuidAt(FlowPruningRun $run, string $nodeId): string {
		return trim((string)($run->state->read(nodeId: $nodeId)[FlowTaskNodeBridgeInterface::SLOT_TASK_UUID] ?? ''));
	}//end taskUuidAt()

	/**
	 * Whether a node reads from any of the cleared places.
	 *
	 * A node's shared input place IS its id ({@see FlowGraph::inPlace()}); a
	 * join's per-edge places are the id followed by the join marker.
	 *
	 * @param string $nodeId The node.
	 * @param array<int, string> $places The cleared places.
	 *
	 * @return boolean True when one of them feeds this node.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function standsOn(string $nodeId, array $places): bool {
		$joinPrefix = $nodeId . FlowGraph::PLACE_JOIN;
		foreach ($places as $place) {
			$place = (string)$place;
			if ($place === $nodeId || str_starts_with($place, $joinPrefix) === true) {
				return true;
			}
		}

		return false;
	}//end standsOn()

	/**
	 * Terminate one task as moot, never letting the hop fail over it.
	 *
	 * Refuses to touch a task that carries no run uuid, or one belonging to a
	 * different run than the one walking: a slot can only ever have been
	 * written by this run, so either mismatch means the slot is stale and the
	 * task is somebody else's.
	 *
	 * @param FlowPruningRun $run    The pruning pass.
	 * @param string         $nodeId The node that raised the task.
	 *
	 * @return boolean True when the task is now terminal (or already was).
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function terminate(FlowPruningRun $run, string $nodeId): bool {
		try {
			return $this->terminateOwned(run: $run, nodeId: $nodeId);
		} catch (Throwable $failure) {
			$this->logger->error(
				message: '[FlowTaskMootness] Could not terminate task ' . $this->taskUuidAt(run: $run, nodeId: $nodeId) . ' of node ' . $nodeId
					. ' after branch pruning; run-terminality propagation remains the backstop: ' . $failure->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->runUuid]
			);

			return false;
		}
	}//end terminate()

	/**
	 * Terminate the node's task as moot when it belongs to the run walking.
	 *
	 * @param FlowPruningRun $run    The pruning pass.
	 * @param string         $nodeId The node that raised the task.
	 *
	 * @return boolean True when terminated, false when the task is not this run's.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-task-whose-run-or-branch-has-died-is-terminated-not-orphaned
	 */
	private function terminateOwned(FlowPruningRun $run, string $nodeId): bool {
		$tasks = $this->container->get(TaskServiceInterface::class);
		$taskUuid = $this->taskUuidAt(run: $run, nodeId: $nodeId);
		$taskRun = trim((string)$tasks->get(uuid: $taskUuid)->getRunUuid());
		if ($taskRun === '' || ($run->runUuid !== '' && $taskRun !== $run->runUuid)) {
			return false;
		}

		$tasks->terminateAsMoot(uuid: $taskUuid, trigger: self::mootTrigger(run: $run, at: ['taskRun' => $taskRun, 'nodeId' => $nodeId]));

		return true;
	}//end terminateOwned()

	/**
	 * The trigger that ends a task whose node a branch decision made unreachable.
	 *
	 * @param FlowPruningRun                          $run The run and the transition that decided.
	 * @param array{taskRun: string, nodeId: string} $at  The run that owns the task, and its node.
	 *
	 * @return TaskTrigger The trigger.
	 */
	private static function mootTrigger(FlowPruningRun $run, array $at): TaskTrigger {
		return new TaskTrigger(
			source: FlowTaskNodeBridgeInterface::ACTOR_PREFIX . $at['taskRun'],
			reason: sprintf(
				"Branch decision at '%s' in run '%s' made node '%s' unreachable; its task can no longer be used.",
				$run->byTransition,
				$at['taskRun'],
				$at['nodeId']
			)
		);
	}//end mootTrigger()
}//end class
