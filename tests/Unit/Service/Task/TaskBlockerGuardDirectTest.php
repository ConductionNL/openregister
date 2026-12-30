<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of TaskBlockerGuard: the blocked state cannot be hand-written
 * (key present, state spelled any way), a task is held back only while its
 * named blocker exists and is open, and the loop check walks at most 50 links.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskBlockerGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskBlockerGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
final class TaskBlockerGuardDirectTest extends TestCase {

	private function guard(array $byUuid): TaskBlockerGuard {
		$mapper = $this->createMock(TaskMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(static function (string $uuid) use ($byUuid): Task {
			if (isset($byUuid[$uuid]) === false) {
				throw new DoesNotExistException('none');
			}

			return $byUuid[$uuid];
		});
		return new TaskBlockerGuard($mapper);
	}//end guard()

	private function task(string $uuid, ?string $blockedBy = null, bool $terminal = false): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setBlockedBy($blockedBy);
		$task->setIsTerminal($terminal);
		return $task;
	}//end task()

	/**
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-the-blocked-state-cannot-be-set-by-hand
	 */
	public function testTheBlockedStateCannotBeHandWritten(): void {
		$guard = $this->guard([]);
		$guard->refuseHandWrittenState([]);
		$guard->refuseHandWrittenState(['state' => 'open', 'blockedBy' => 'other']);
		$guard->refuseHandWrittenState(['state' => 'unblocked']);

		foreach ([['blocked' => false], ['blocked' => null], ['state' => 'blocked'], ['state' => ' Blocked '], ['state' => 'BLOCKED']] as $data) {
			try {
				$guard->refuseHandWrittenState($data);
				$this->fail('Expected a refusal for '.json_encode($data));
			} catch (TaskValidationException $e) {
				$this->assertStringStartsWith('A task is blocked while the task it names in blockedBy is open.', $e->getMessage());
			}
		}
	}//end testTheBlockedStateCannotBeHandWritten()

	public function testATaskIsHeldBackOnlyWhileItsBlockerIsOpen(): void {
		$guard = $this->guard([
			'open' => $this->task('open'),
			'done' => $this->task('done', null, true),
		]);

		$this->assertFalse($guard->isHeldBack($this->task('t')));
		$this->assertFalse($guard->isHeldBack($this->task('t', '')));
		$this->assertTrue($guard->isHeldBack($this->task('t', 'open')));
		$this->assertFalse($guard->isHeldBack($this->task('t', 'done')));
		$this->assertFalse($guard->isHeldBack($this->task('t', 'gone')));

		$guard->assertNotHeldBack($this->task('t', 'done'));
		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('No such task.');
		$guard->assertNotHeldBack($this->task('t', 'open'));
	}//end testATaskIsHeldBackOnlyWhileItsBlockerIsOpen()

	public function testANullTerminalFlagStillHoldsBack(): void {
		$blocker = $this->task('open');
		$blocker->setIsTerminal(null);
		$this->assertTrue($this->guard(['open' => $blocker])->isHeldBack($this->task('t', 'open')));
	}//end testANullTerminalFlagStillHoldsBack()

	private function chainBackTo(int $links): array {
		// A chain c1 -> ... -> cN -> t, keyed by uuid.
		$byUuid = [];
		for ($i = 1; $i <= $links; $i++) {
			$next = 'c'.($i + 1);
			if ($i === $links) {
				$next = 't';
			}

			$byUuid['c'.$i] = $this->task('c'.$i, $next);
		}

		return $byUuid;
	}//end chainBackTo()

	public function testTheLoopCheckWalksAtMostFiftyLinks(): void {
		// Fifty links back to t: the first is read by the declaration check, the walk finds the rest.
		$this->expectLoop($this->chainBackTo(50), true);
		// One link longer: the walk gives up and accepts.
		$this->expectLoop($this->chainBackTo(51), false);
	}//end testTheLoopCheckWalksAtMostFiftyLinks()

	public function testAChainThatEndsOrBreaksIsNoLoop(): void {
		$this->expectLoop(['c1' => $this->task('c1', 'c2'), 'c2' => $this->task('c2')], false);
		$this->expectLoop(['c1' => $this->task('c1', 'missing')], false);
		$this->expectLoop(['c1' => $this->task('c1', 't')], true);
	}//end testAChainThatEndsOrBreaksIsNoLoop()

	private function expectLoop(array $byUuid, bool $loop): void {
		$guard = $this->guard($byUuid);
		try {
			$guard->assertDeclarable($this->task('t', 'c1'));
			$this->assertFalse($loop, 'Expected a loop refusal.');
		} catch (TaskValidationException $e) {
			$this->assertTrue($loop, 'Unexpected refusal: '.$e->getMessage());
			$this->assertSame("blockedBy 'c1' would make a loop: that task already waits, through its chain, on this one.", $e->getMessage());
		}
	}//end expectLoop()
}//end class
