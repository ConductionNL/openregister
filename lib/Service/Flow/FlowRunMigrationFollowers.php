<?php

/**
 * What follows a run to the version it is migrated to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Once a migrated run is written, the work bound to the nodes it moved
 * follows it: open timers on a moved node are superseded, open tasks are
 * re-pointed at the step their node moved to, and streams move to the place
 * their node moved to. A write that fails is logged and counted as not moved;
 * the migration itself stands.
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
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Supersedes the timers, re-points the tasks and moves the streams of a migrated run.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Split off FlowRunMigrationService,
 *  which carries the same suppression: following a run spans its timers,
 *  tasks and streams and the entities and contracts of each. Splitting the three
 *  apart would scatter the one place that says what follows a migrated run.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class FlowRunMigrationFollowers {

	/**
	 * What a migration is called on a superseded timer and in the run log.
	 *
	 * ONE literal, used by both, because a reader correlating a timer with the
	 * log entry that caused it has to be able to match on something.
	 *
	 * @var string
	 */
	public const LOG_ENTRY = 'migrated';

	/**
	 * Constructor.
	 *
	 * @param FlowRunMigrationTimers         $timers  Open timers of a run, and their supersession.
	 * @param LoggerInterface                $logger  Logs a timer, task or stream that did not follow.
	 * @param TaskMapperInterface|null       $tasks   The open tasks a run raised, re-pointed at the node they moved to.
	 * @param FlowStreamMapperInterface|null $streams The run's streams, moved to the place their node moved to.
	 */
	public function __construct(
		private readonly FlowRunMigrationTimers $timers,
		private readonly LoggerInterface $logger,
		private readonly ?TaskMapperInterface $tasks = null,
		private readonly ?FlowStreamMapperInterface $streams = null,
	) {
	}//end __construct()

	/**
	 * Supersede the open timers whose node moved under the mapping (D-4).
	 *
	 * 🔑 ONLY THE ONES WHOSE NODE CHANGED. A timer on a node the target kept
	 * under the same id is measuring the same wait against the same deadline,
	 * and re-arming it would restart a clock the applicant is already counting.
	 * Elapsed time is kept either way: `supersede()` re-arms from the anchoring
	 * event, not from now.
	 *
	 * @param FlowRunMigration $migration The run, node mapping and actor.
	 *
	 * @return int How many were superseded.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function supersedeTimers(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === []) {
			return 0;
		}

		$moved = 0;
		foreach ($this->timers->timers->findOpenByRun(runUuid: $migration->runUuid) as $timer) {
			if (self::nodeMoved(timer: $timer, mapping: $mapping) === true && $this->supersede(timer: $timer, migration: $migration) === true) {
				$moved++;
			}
		}

		return $moved;
	}//end supersedeTimers()
	/**
	 * Re-point the run's open tasks and move its streams to the nodes they moved to.
	 *
	 * @param FlowRunMigration $migration The applied migration.
	 *
	 * @return int How many tasks and streams were moved.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function retarget(FlowRunMigration $migration): int {
		return ($this->retargetTasks(migration: $migration) + $this->moveStreams(migration: $migration));
	}//end retarget()
	/**
	 * A by-place map with each mapped node's key renamed, a join place's edge suffix kept.
	 *
	 * @param array<string, mixed>  $byPlace Values keyed by place.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return array<string, mixed> The same values under their new places.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function rekeyed(array $byPlace, array $mapping): array {
		$moved = [];
		foreach ($byPlace as $place => $value) {
			[$nodeId, $suffix] = self::splitPlace(place: (string)$place);
			$target = (string)($mapping[$nodeId] ?? $nodeId);
			$moved[explode(FlowGraph::PLACE_JOIN, $target, 2)[0] . $suffix] = $value;
		}

		return $moved;
	}//end rekeyed()
	/**
	 * A place split into its node id and a join place's edge suffix ('' when it is no join place).
	 *
	 * @param string $place The place.
	 *
	 * @return array{0: string, 1: string} [nodeId, suffix]
	 */
	private static function splitPlace(string $place): array {
		$joinAt = strpos($place, FlowGraph::PLACE_JOIN);
		if ($joinAt === false) {
			return [$place, ''];
		}

		return [substr($place, 0, $joinAt), substr($place, $joinAt)];
	}//end splitPlace()
	/**
	 * Whether a timer's node is one the mapping moves.
	 *
	 * @param FlowTimer             $timer   The open timer.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return boolean True when the timer's node is mapped.
	 */
	private static function nodeMoved(FlowTimer $timer, array $mapping): bool {
		$nodeId = trim((string)$timer->getNodeId());

		return $nodeId !== '' && array_key_exists($nodeId, $mapping) === true;
	}//end nodeMoved()
	/**
	 * Supersede one timer, logging rather than failing when it cannot be.
	 *
	 * NOT fatal to the migration, and said out loud. The run has already
	 * moved; refusing here would leave it on the target version with the
	 * caller told it failed, which is the one state nobody can act on.
	 *
	 * @param FlowTimer        $timer     The open timer.
	 * @param FlowRunMigration $migration The run and actor.
	 *
	 * @return boolean True when superseded.
	 */
	private function supersede(FlowTimer $timer, FlowRunMigration $migration): bool {
		$uuid = (string)$timer->getUuid();
		try {
			$this->timers->timerService->supersede(
				move: new TimerAnchorMove(uuid: $uuid, anchorEventAt: new DateTime()),
				change: new TimerChange(reason: self::LOG_ENTRY, actor: $migration->actor)
			);
		} catch (Throwable $e) {
			return $this->notSuperseded(message: 'run ' . $migration->runUuid . ' migrated, but timer ' . $uuid, error: $e);
		}

		return true;
	}//end supersede()
	/**
	 * Log a timer that could not be superseded, and count it as not
	 * superseded. Logged, not fatal: the run has already moved.
	 *
	 * @param string    $message Which run and which timer.
	 * @param Throwable $error   Why it could not be superseded.
	 *
	 * @return boolean Always false.
	 */
	private function notSuperseded(string $message, Throwable $error): bool {
		$this->logger->error(
			message: '[FlowRunMigrationService] ' . $message . ' could not be superseded: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return false;
	}//end notSuperseded()
	/**
	 * Point the run's open tasks at the node the mapping moved them to.
	 *
	 * A task names the step that raised it, and its form and its completion
	 * are resolved against the run's graph by that name. Left on the old name,
	 * a task whose step was renamed cannot be completed on the target version
	 * ("Version 2 has no step ..."), so the run parks for good. Like the
	 * timers, a task that cannot be re-pointed is logged, not fatal: the run
	 * has already moved.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 *
	 * @return int How many tasks were re-pointed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function retargetTasks(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === [] || $this->tasks === null) {
			return 0;
		}

		$retargeted = 0;
		foreach ($this->tasks->findOpenByRunUuid(runUuid: $migration->runUuid) as $task) {
			$retargeted += $this->retargetTask(migration: $migration, task: $task);
		}

		return $retargeted;
	}//end retargetTasks()
	/**
	 * Point one open task at the step the mapping moved its node to; a task on an unmoved node stays.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 * @param Task             $task      One of the run's open tasks.
	 *
	 * @return int 1 when the task was re-pointed, else 0.
	 */
	private function retargetTask(FlowRunMigration $migration, Task $task): int {
		$target = self::mappedStep(nodeId: trim((string)$task->getNodeId()), mapping: $migration->mapping());
		if ($this->tasks === null || $target === '') {
			return 0;
		}

		return $this->movedOrNot(
			write: function () use ($task, $target): void {
				$task->setNodeId($target);
				$this->tasks->update($task);
			},
			message: 'task ' . (string)$task->getUuid() . ' of migrated run ' . $migration->runUuid . ' still names its old step'
		);
	}//end retargetTask()
	/**
	 * The step a mapping moves a node to, without a join place's edge suffix; '' when it does not move it.
	 *
	 * @param string                $nodeId  The task's step.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string The new step, or '' when the mapping leaves the node where it is.
	 */
	private static function mappedStep(string $nodeId, array $mapping): string {
		if ($nodeId === '' || array_key_exists($nodeId, $mapping) === false) {
			return '';
		}

		$target = explode(FlowGraph::PLACE_JOIN, (string)$mapping[$nodeId], 2)[0];
		if ($target === $nodeId) {
			return '';
		}

		return $target;
	}//end mappedStep()
	/**
	 * Move the run's live streams to the place their node moved to.
	 *
	 * A completed task finds the stream to wake by the place it stands on;
	 * on a renamed node it found none and the run did not continue. Logged,
	 * not fatal, for the same reason as the timers and tasks.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 *
	 * @return int How many streams were moved.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function moveStreams(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === [] || $this->streams === null) {
			return 0;
		}

		$moved = 0;
		foreach ($this->streams->findByRun(runUuid: $migration->runUuid) as $stream) {
			$moved += $this->moveStream(migration: $migration, stream: $stream);
		}

		return $moved;
	}//end moveStreams()
	/**
	 * Move one live stream to the place its node moved to; a terminal or unplaced stream stays.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 * @param FlowStream       $stream    One of the run's streams.
	 *
	 * @return int 1 when the stream was moved, else 0.
	 */
	private function moveStream(FlowRunMigration $migration, FlowStream $stream): int {
		$place  = (string)$stream->getPlace();
		$target = $this->streamTarget(stream: $stream, mapping: $migration->mapping());
		if ($this->streams === null || $target === null) {
			return 0;
		}

		return $this->movedOrNot(
			write: function () use ($stream, $target): void {
				$stream->setPlace($target);
				$this->streams->update($stream);
			},
			message: 'a stream of migrated run ' . $migration->runUuid . ' still stands on ' . $place
		);
	}//end moveStream()
	/**
	 * The place a live stream moves to; null for a terminal or unplaced stream, or one the mapping leaves where it is.
	 *
	 * @param FlowStream            $stream  One of the run's streams.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string|null The new place, or null when the stream stays.
	 */
	private function streamTarget(FlowStream $stream, array $mapping): ?string {
		$place = (string)$stream->getPlace();
		if ($stream->isTerminal() === true || $place === '') {
			return null;
		}

		$target = (string)array_key_first($this->rekeyed(byPlace: [$place => true], mapping: $mapping));
		if ($target === $place) {
			return null;
		}

		return $target;
	}//end streamTarget()
	/**
	 * Run the write that moves a stream or task: 1 when it succeeds, else
	 * the failure logged and 0.
	 *
	 * @param callable(): void $write   The write that moves it.
	 * @param string           $message What stays behind, and where, should the write fail.
	 *
	 * @return int 1 when moved, else 0.
	 */
	private function movedOrNot(callable $write, string $message): int {
		try {
			$write();
			return 1;
		} catch (Throwable $e) {
			return $this->notMoved(message: $message, error: $e);
		}
	}//end movedOrNot()
	/**
	 * Log a stream or task that could not follow its node, and count it as not moved.
	 *
	 * Logged, not fatal: the run has already moved.
	 *
	 * @param string    $message What stayed behind, and where.
	 * @param Throwable $error   Why it could not be moved.
	 *
	 * @return int Always 0: nothing was moved.
	 */
	private function notMoved(string $message, Throwable $error): int {
		$this->logger->error(
			message: '[FlowRunMigrationService] ' . $message . ': ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $error]
		);
		return 0;
	}//end notMoved()
}//end class
