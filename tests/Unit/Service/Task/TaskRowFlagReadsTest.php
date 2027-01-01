<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskBlockerMapperInterface;
use OCA\OpenRegister\Service\Task\TaskFormResolverInterface;
use OCA\OpenRegister\Service\Task\TaskInboxRowFlags;
use OCA\OpenRegister\Service\Task\TaskRowFlagReads;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The per-row flags of the task inbox: assignee absence, open blockers, form surface and due dates.
 */
final class TaskRowFlagReadsTest extends TestCase {
	private static function task(string $performerType = 'user', string $assignee = 'alice', string $blockedBy = ''): Task {
		$task = new Task();
		$task->setUuid('t-' . $assignee . $blockedBy);
		$task->setPerformerType($performerType);
		$task->setAssignee($assignee);
		$task->setBlockedBy($blockedBy);
		return $task;
	}

	public function testNoSubstitutionServiceMeansNoAbsenceFields(): void {
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(), logger: new NullLogger());

		$this->assertSame([], $reads->absenceFields(task: self::task()));
	}

	public function testAnAbsentUserAssigneeIsFlaggedWithTheEndAndAskedOnce(): void {
		$substitution = $this->createMock(TaskSubstitution::class);
		$substitution->expects($this->once())->method('absenceOf')->with('alice')->willReturn(['end' => '2027-01-04']);
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(substitution: $substitution), logger: new NullLogger());

		$this->assertSame(['assigneeAbsent' => true, 'absentUntil' => '2027-01-04'], $reads->absenceFields(task: self::task()));
		$this->assertSame(['assigneeAbsent' => true, 'absentUntil' => '2027-01-04'], $reads->absenceFields(task: self::task()));
	}

	public function testAPresentAssigneeIsNotFlagged(): void {
		$substitution = $this->createMock(TaskSubstitution::class);
		$substitution->method('absenceOf')->willReturn(null);
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(substitution: $substitution), logger: new NullLogger());

		$this->assertSame(['assigneeAbsent' => false, 'absentUntil' => null], $reads->absenceFields(task: self::task()));
	}

	public function testAGroupOrUnassignedTaskIsNeverAbsent(): void {
		$substitution = $this->createMock(TaskSubstitution::class);
		$substitution->expects($this->never())->method('absenceOf');
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(substitution: $substitution), logger: new NullLogger());

		$this->assertSame(['assigneeAbsent' => false, 'absentUntil' => null], $reads->absenceFields(task: self::task(performerType: 'group')));
		$this->assertSame(['assigneeAbsent' => false, 'absentUntil' => null], $reads->absenceFields(task: self::task(assignee: '  ')));
	}

	public function testOpenBlockersAreAskedOnceForEachDistinctBlocker(): void {
		$blockers = $this->createMock(TaskBlockerMapperInterface::class);
		$blockers->expects($this->once())->method('openBlockerUuids')->with(['b-1', 'b-2'])->willReturn(['b-2']);
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(blockers: $blockers), logger: new NullLogger());

		$open = $reads->openBlockers(tasks: [
			self::task(blockedBy: 'b-1'),
			self::task(blockedBy: ''),
			self::task(blockedBy: 'b-2'),
			self::task(blockedBy: 'b-1'),
		]);

		$this->assertSame(['b-2'], $open);
	}

	public function testOpenBlockersAnswerEmptyWithoutBlockersOrAMapperOrWhenTheReadFails(): void {
		$blockers = $this->createMock(TaskBlockerMapperInterface::class);
		$blockers->method('openBlockerUuids')->willThrowException(new RuntimeException('db'));

		$withMapper    = new TaskRowFlagReads(flags: new TaskInboxRowFlags(blockers: $blockers), logger: new NullLogger());
		$withoutMapper = new TaskRowFlagReads(flags: new TaskInboxRowFlags(), logger: new NullLogger());

		$this->assertSame([], $withMapper->openBlockers(tasks: [self::task()]));
		$this->assertSame([], $withoutMapper->openBlockers(tasks: [self::task(blockedBy: 'b-1')]));
		$this->assertSame([], $withMapper->openBlockers(tasks: [self::task(blockedBy: 'b-1')]));
	}

	public function testTheFormSurfaceComesFromTheResolverAndIsEmptyOnFailure(): void {
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(), logger: new NullLogger());
		$forms = $this->createMock(TaskFormResolverInterface::class);
		$forms->method('describe')->willReturnOnConsecutiveCalls(['form' => 'intake'], $this->throwException(new RuntimeException('bad form')));

		$this->assertSame([], $reads->formSurface(task: self::task(), forms: null));
		$this->assertSame(['form' => 'intake'], $reads->formSurface(task: self::task(), forms: $forms));
		$this->assertSame([], $reads->formSurface(task: self::task(), forms: $forms));
	}

	public function testDueFieldsCountTheDaysToOrPastTheDeadline(): void {
		$reads = new TaskRowFlagReads(flags: new TaskInboxRowFlags(), logger: new NullLogger());
		$now   = new DateTimeImmutable('2026-12-26T12:00:00+00:00');
		$soon  = self::task();
		$soon->setDueAt(new DateTime('2026-12-29T12:00:00+00:00'));
		$late = self::task();
		$late->setDueAt(new DateTime('2026-12-24T12:00:00+00:00'));

		$this->assertSame(['overdue' => false, 'daysUntilDue' => 3, 'daysOverdue' => null], $reads->dueFields(task: $soon, now: $now));
		$this->assertSame(['overdue' => true, 'daysUntilDue' => null, 'daysOverdue' => 2], $reads->dueFields(task: $late, now: $now));
		$this->assertSame(['overdue' => false, 'daysUntilDue' => null, 'daysOverdue' => null], $reads->dueFields(task: self::task(), now: $now));
	}
}
