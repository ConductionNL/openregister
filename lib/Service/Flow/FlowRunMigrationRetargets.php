<?php

/**
 * Re-points a migrated run's open tasks and streams at the nodes they moved to.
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
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-points a migrated run's open tasks and streams at the nodes they moved to.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */
class FlowRunMigrationRetargets {

	/**
	 * The task mapper, when there is one.
	 *
	 * @var TaskMapper|null
	 */
	private readonly ?TaskMapper $tasks;

	/**
	 * The stream mapper, when there is one.
	 *
	 * @var FlowStreamMapperInterface|null
	 */
	private readonly ?FlowStreamMapperInterface $streams;

	/**
	 * Maps a node onto its target.
	 *
	 * @var FlowRunMigrationMapping
	 */
	private readonly FlowRunMigrationMapping $mapping;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface          $logger The logger.
	 * @param FlowRunMigrationStores   $stores The task and stream stores.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		FlowRunMigrationStores $stores,
	) {
		$this->tasks   = $stores->tasks;
		$this->streams = $stores->streams;
		$this->mapping = new FlowRunMigrationMapping();
	}//end __construct()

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
	public function moveStreams(FlowRunMigration $migration): int {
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
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function moveStream(FlowRunMigration $migration, FlowStream $stream): int {
		$place  = (string)$stream->getPlace();
		$target = $this->mapping->streamTarget(stream: $stream, mapping: $migration->mapping());
		if ($this->streams === null || $target === null) {
			return 0;
		}

		try {
			$stream->setPlace($target);
			$this->streams->update($stream);
			return 1;
		} catch (Throwable $e) {
			return $this->notMoved(message: 'a stream of migrated run '.$migration->runUuid.' still stands on '.$place, error: $e);
		}
	}//end moveStream()

	/**
	 * Log a stream or task that could not follow its node, and count it as not moved.
	 *
	 * Logged, not fatal: the run has already moved.
	 *
	 * @param string    $message What stayed behind, and where.
	 * @param Throwable $error   Why it could not be moved.
	 *
	 * @return int Always 0: nothing was moved.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function notMoved(string $message, Throwable $error): int {
		$this->logger->error(
			message: '[FlowRunMigrationService] ' . $message . ': ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $error]
		);
		return 0;
	}//end notMoved()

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
	public function retargetTasks(FlowRunMigration $migration): int {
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
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function retargetTask(FlowRunMigration $migration, Task $task): int {
		$target = $this->mapping->mappedStep(nodeId: trim((string)$task->getNodeId()), mapping: $migration->mapping());
		if ($this->tasks === null || $target === '') {
			return 0;
		}

		try {
			$task->setNodeId($target);
			$this->tasks->update($task);
			return 1;
		} catch (Throwable $e) {
			return $this->notMoved(message: 'task '.(string)$task->getUuid().' of migrated run '.$migration->runUuid.' still names its old step', error: $e);
		}
	}//end retargetTask()
}//end class
