<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationFollowers;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationTimers;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * What follows a migrated run: timers on a moved node are superseded, open
 * tasks re-pointed and live streams moved; a failed write is logged and not
 * counted.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class FlowRunMigrationFollowersTest extends TestCase {

	private const RUN = 'run-1';

	/**
	 * A migration of the run that renames the review step to assess.
	 *
	 * @param array<string, string> $mapping Old node to new node.
	 *
	 * @return FlowRunMigration
	 */
	private static function migration(array $mapping=['review' => 'assess']): FlowRunMigration {
		return (new FlowRunMigration(runUuid: self::RUN, targetVersion: 3, reason: 'renamed', actor: 'anna'))->withPlan(mapping: $mapping, dryRun: false);
	}//end migration()

	/**
	 * An open timer on a node.
	 *
	 * @param string $uuid   The timer.
	 * @param string $nodeId Its node.
	 *
	 * @return FlowTimer
	 */
	private static function timer(string $uuid, string $nodeId): FlowTimer {
		$timer = new FlowTimer();
		$timer->setUuid($uuid);
		$timer->setNodeId($nodeId);
		return $timer;
	}//end timer()

	public function testOnlyTheTimersOnAMovedNodeAreSupersededAsMigrated(): void {
		$timers = $this->createMock(FlowTimerMapperInterface::class);
		$timers->method('findOpenByRun')->with(self::RUN)->willReturn([self::timer('tm-1', 'review'), self::timer('tm-2', 'intake')]);
		$service = $this->createMock(FlowTimerService::class);
		$service->expects(self::once())->method('supersede')->with(
			self::callback(static fn ($move): bool => $move->uuid === 'tm-1'),
			self::callback(static fn (TimerChange $change): bool => $change->reason === FlowRunMigrationFollowers::LOG_ENTRY && $change->actor === 'anna')
		);

		$followers = new FlowRunMigrationFollowers(timers: new FlowRunMigrationTimers(timers: $timers, timerService: $service), logger: new NullLogger());

		self::assertSame(1, $followers->supersedeTimers(migration: self::migration()));
	}//end testOnlyTheTimersOnAMovedNodeAreSupersededAsMigrated()

	public function testATimerThatCannotBeSupersededIsLoggedAndNotCounted(): void {
		$timers = $this->createMock(FlowTimerMapperInterface::class);
		$timers->method('findOpenByRun')->willReturn([self::timer('tm-1', 'review')]);
		$service = $this->createMock(FlowTimerService::class);
		$service->method('supersede')->willThrowException(new RuntimeException('locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');

		$followers = new FlowRunMigrationFollowers(timers: new FlowRunMigrationTimers(timers: $timers, timerService: $service), logger: $logger);

		self::assertSame(0, $followers->supersedeTimers(migration: self::migration()));
	}//end testATimerThatCannotBeSupersededIsLoggedAndNotCounted()

	public function testAnEmptyMappingMovesNothing(): void {
		$timers = $this->createMock(FlowTimerMapperInterface::class);
		$timers->expects(self::never())->method('findOpenByRun');
		$tasks = $this->createMock(TaskMapperInterface::class);
		$tasks->expects(self::never())->method('findOpenByRunUuid');

		$followers = new FlowRunMigrationFollowers(
			timers: new FlowRunMigrationTimers(timers: $timers, timerService: $this->createMock(FlowTimerService::class)),
			logger: new NullLogger(),
			tasks: $tasks
		);

		self::assertSame(0, $followers->supersedeTimers(migration: self::migration(mapping: [])));
		self::assertSame(0, $followers->retarget(migration: self::migration(mapping: [])));
	}//end testAnEmptyMappingMovesNothing()

	public function testTasksAndLiveStreamsOnAMovedNodeFollowIt(): void {
		$moved = new Task();
		$moved->setUuid('t-1');
		$moved->setNodeId('review');
		$stays = new Task();
		$stays->setUuid('t-2');
		$stays->setNodeId('intake');
		$tasks = $this->createMock(TaskMapperInterface::class);
		$tasks->method('findOpenByRunUuid')->with(self::RUN)->willReturn([$moved, $stays]);
		$tasks->expects(self::once())->method('update')->with($moved)->willReturnArgument(0);

		$joining = new FlowStream();
		$joining->setPlace('review#e3');
		$joining->setStatus('active');
		$streams = $this->createMock(FlowStreamMapperInterface::class);
		$streams->method('findByRun')->with(self::RUN)->willReturn([$joining]);
		$streams->expects(self::once())->method('update')->willReturnArgument(0);

		$followers = new FlowRunMigrationFollowers(
			timers: new FlowRunMigrationTimers(timers: $this->createMock(FlowTimerMapperInterface::class), timerService: $this->createMock(FlowTimerService::class)),
			logger: new NullLogger(),
			tasks: $tasks,
			streams: $streams
		);

		self::assertSame(2, $followers->retarget(migration: self::migration()));
		self::assertSame('assess', $moved->getNodeId());
		self::assertSame('intake', $stays->getNodeId());
		self::assertSame('assess#e3', $joining->getPlace());
	}//end testTasksAndLiveStreamsOnAMovedNodeFollowIt()

	public function testATaskThatCannotBeSavedIsLoggedAndNotCounted(): void {
		$task = new Task();
		$task->setUuid('t-1');
		$task->setNodeId('review');
		$tasks = $this->createMock(TaskMapperInterface::class);
		$tasks->method('findOpenByRunUuid')->willReturn([$task]);
		$tasks->method('update')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');

		$followers = new FlowRunMigrationFollowers(
			timers: new FlowRunMigrationTimers(timers: $this->createMock(FlowTimerMapperInterface::class), timerService: $this->createMock(FlowTimerService::class)),
			logger: $logger,
			tasks: $tasks
		);

		self::assertSame(0, $followers->retarget(migration: self::migration()));
	}//end testATaskThatCannotBeSavedIsLoggedAndNotCounted()

	public function testRekeyedMovesTheNodeAndKeepsTheJoinSuffix(): void {
		$followers = new FlowRunMigrationFollowers(
			timers: new FlowRunMigrationTimers(timers: $this->createMock(FlowTimerMapperInterface::class), timerService: $this->createMock(FlowTimerService::class)),
			logger: new NullLogger()
		);

		self::assertSame(
			['assess' => 1, 'assess#e3' => 2, 'intake' => 3],
			$followers->rekeyed(byPlace: ['review' => 1, 'review#e3' => 2, 'intake' => 3], mapping: ['review' => 'assess'])
		);
	}//end testRekeyedMovesTheNodeAndKeepsTheJoinSuffix()
}//end class
