<?php

/**
 * A calendar write-back refusal whose audit row is already written: the task
 * projection is put back, the actor is told, the refusal is logged, and no
 * second audit row is written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;
use OCA\OpenRegister\Service\Task\TaskProjectionService;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackAttempt;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusal;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalAudit;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * WriteBackRefusal::refuseRecorded.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\WriteBack\WriteBackAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalAudit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\WriteBack\WriteBackRefusalNotice::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
class WriteBackRefuseRecordedTest extends TestCase {

	public function testARecordedRefusalReconcilesTellsAndLogsWithoutAuditingAgain(): void {
		$task = new Task();
		$task->setId(41);
		$task->setUuid('task-1');
		$attempt = new WriteBackAttempt('task-1', $task, 'complete', 'anna');

		$audits = $this->createMock(TaskAuditMapperInterface::class);
		$auditCalls = 0;
		$audits->method($this->anything())->willReturnCallback(static function () use (&$auditCalls): void {
			$auditCalls++;
		});
		$projections = $this->createMock(TaskProjectionService::class);
		$projections->expects($this->once())->method('reconcileTask')->with($this->identicalTo($task));
		$notices  = [];
		$notifier = $this->createMock(NotificationRulesInterface::class);
		$notifier->expects($this->once())->method('notifyTransition')->willReturnCallback(
			static function ($notified, TransitionNotice $notice) use (&$notices, $task): void {
				self::assertSame($task, $notified);
				$notices[] = $notice;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[TaskVtodoWriteBackGate] Refused a calendar write-back: completed in another app',
			['task' => 'task-1', 'verb' => 'complete', 'actor' => 'anna']
		);

		$refusal = new WriteBackRefusal(
			new WriteBackRefusalAudit($audits, $this->createMock(LoggerInterface::class)),
			$projections,
			new WriteBackRefusalNotice($notifier, $this->createMock(LoggerInterface::class)),
			$logger
		);
		$refusal->refuseRecorded($attempt, 'completed in another app');

		$this->assertSame(0, $auditCalls, 'A recorded refusal must not write a second audit row');
		$this->assertCount(1, $notices);
		$this->assertSame(['writeBackActor' => 'anna', 'writeBackReason' => 'completed in another app'], $notices[0]->extra);
		$this->assertSame(NotificationRulesInterface::ACTION_WRITE_BACK_REFUSED, $notices[0]->context['action']);
	}//end testARecordedRefusalReconcilesTellsAndLogsWithoutAuditingAgain()
}//end class
