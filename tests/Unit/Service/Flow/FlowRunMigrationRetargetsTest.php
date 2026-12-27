<?php

/**
 * Direct tests for FlowRunMigrationRetargets and FlowRunMigrationStores: re-pointing a migrated run's tasks and streams.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationRetargets;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationStores;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowRunMigrationRetargets
 * @covers \OCA\OpenRegister\Service\Flow\FlowRunMigrationStores
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunMigration
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunMigrationMapping
 * @uses \OCA\OpenRegister\Service\Flow\FlowGraph
 */
final class FlowRunMigrationRetargetsTest extends TestCase {

	/**
	 * A migration of run `r-1` with the given node mapping.
	 *
	 * @param array<string, string> $mapping The node mapping.
	 *
	 * @return FlowRunMigration
	 */
	private function migration(array $mapping): FlowRunMigration {
		$request = new FlowRunMigration(runUuid: 'r-1', targetVersion: 2, reason: 'renamed', actor: 'anna');

		return $request->withPlan(mapping: $mapping, dryRun: false);
	}//end migration()

	/**
	 * A task on the given node.
	 *
	 * @param string $nodeId The node.
	 *
	 * @return Task
	 */
	private function task(string $nodeId): Task {
		$task = new Task();
		$task->setNodeId($nodeId);

		return $task;
	}//end task()

	/**
	 * A live stream on the given place.
	 *
	 * @param string $place The place.
	 *
	 * @return FlowStream
	 */
	private function stream(string $place): FlowStream {
		$stream = new FlowStream();
		$stream->setPlace($place);
		$stream->setStatus('active');

		return $stream;
	}//end stream()

	/**
	 * The stores value object carries the two mappers it was given, and either may be absent.
	 *
	 * @return void
	 */
	public function testTheStoresCarryTheirMappers(): void {
		$tasks   = $this->createMock(TaskMapper::class);
		$streams = $this->createMock(FlowStreamMapperInterface::class);

		$full  = new FlowRunMigrationStores(tasks: $tasks, streams: $streams);
		$empty = new FlowRunMigrationStores();

		$this->assertSame($tasks, $full->tasks);
		$this->assertSame($streams, $full->streams);
		$this->assertNull($empty->tasks);
		$this->assertNull($empty->streams);
	}//end testTheStoresCarryTheirMappers()

	/**
	 * Open tasks on a renamed node are re-pointed and saved; tasks on other nodes are left alone.
	 *
	 * @return void
	 */
	public function testTasksOnARenamedNodeAreRepointed(): void {
		$moved = $this->task('old');
		$other = $this->task('other');
		$tasks = $this->createMock(TaskMapper::class);
		$tasks->method('findOpenByRunUuid')->with('r-1')->willReturn([$moved, $other]);
		$tasks->expects($this->once())->method('update')->with($moved);
		$retargets = new FlowRunMigrationRetargets(logger: $this->createMock(LoggerInterface::class), stores: new FlowRunMigrationStores(tasks: $tasks));

		$this->assertSame(1, $retargets->retargetTasks(migration: $this->migration(['old' => 'new'])));
		$this->assertSame('new', $moved->getNodeId());
		$this->assertSame('other', $other->getNodeId());
	}//end testTasksOnARenamedNodeAreRepointed()

	/**
	 * Without a task mapper, or without a mapping, nothing is re-pointed.
	 *
	 * @return void
	 */
	public function testNoMapperOrNoMappingGivesZero(): void {
		$logger  = $this->createMock(LoggerInterface::class);
		$tasks   = $this->createMock(TaskMapper::class);
		$tasks->expects($this->never())->method('findOpenByRunUuid');
		$streams = $this->createMock(FlowStreamMapperInterface::class);
		$streams->expects($this->never())->method('findByRun');

		$bare       = new FlowRunMigrationRetargets(logger: $logger, stores: new FlowRunMigrationStores());
		$withTasks  = new FlowRunMigrationRetargets(logger: $logger, stores: new FlowRunMigrationStores(tasks: $tasks));
		$withStream = new FlowRunMigrationRetargets(logger: $logger, stores: new FlowRunMigrationStores(streams: $streams));

		$this->assertSame(0, $bare->retargetTasks(migration: $this->migration(['a' => 'b'])));
		$this->assertSame(0, $bare->moveStreams(migration: $this->migration(['a' => 'b'])));
		$this->assertSame(0, $withTasks->retargetTasks(migration: $this->migration([])));
		$this->assertSame(0, $withStream->moveStreams(migration: $this->migration([])));
	}//end testNoMapperOrNoMappingGivesZero()

	/**
	 * Live streams on a renamed place move to the new place and are saved; others stay.
	 *
	 * @return void
	 */
	public function testStreamsOnARenamedPlaceMove(): void {
		$moved   = $this->stream('old#e1');
		$other   = $this->stream('same');
		$streams = $this->createMock(FlowStreamMapperInterface::class);
		$streams->method('findByRun')->with('r-1')->willReturn([$moved, $other]);
		$streams->expects($this->once())->method('update')->with($moved);
		$stores    = new FlowRunMigrationStores(streams: $streams);
		$retargets = new FlowRunMigrationRetargets(logger: $this->createMock(LoggerInterface::class), stores: $stores);

		$this->assertSame(1, $retargets->moveStreams(migration: $this->migration(['old' => 'new'])));
		$this->assertSame('new#e1', $moved->getPlace());
		$this->assertSame('same', $other->getPlace());
	}//end testStreamsOnARenamedPlaceMove()

	/**
	 * A failing save is logged against the run and not counted, and the other tasks are still tried.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndNotCounted(): void {
		$first  = $this->task('old');
		$second = $this->task('old');
		$tasks  = $this->createMock(TaskMapper::class);
		$tasks->method('findOpenByRunUuid')->willReturn([$first, $second]);
		$calls = 0;
		$tasks->method('update')->willReturnCallback(
			static function ($task) use (&$calls) {
				$calls++;
				if ($calls === 1) {
					throw new Exception('db down');
				}

				return $task;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('db down'));
		$retargets = new FlowRunMigrationRetargets(logger: $logger, stores: new FlowRunMigrationStores(tasks: $tasks));

		$this->assertSame(1, $retargets->retargetTasks(migration: $this->migration(['old' => 'new'])));
	}//end testAFailingSaveIsLoggedAndNotCounted()
}//end class
