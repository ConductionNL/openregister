<?php

/**
 * Tail test for TaskNotificationListener: a task without a uuid has no notification to withdraw.
 *
 * A terminal transition of a task that has no uuid withdraws nothing (there is
 * no object id to name), and the transition is still notified.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-notification-for-an-answered-task-is-withdrawn
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Event\TaskTransitionedEvent;
use OCA\OpenRegister\Listener\TaskNotificationListener;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCP\Notification\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(TaskNotificationListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractTaskEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\TaskTransitionedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TaskNotificationListenerTailTest extends TestCase {

	public function testATaskWithoutAUuidHasNothingToWithdraw(): void {
		$task = new Task();
		$task->setState(Task::STATE_TERMINATED);
		$task->setIsTerminal(true);
		$task->setLastAction('terminate');
		$task->setPerformerType(Task::PERFORMER_USER);

		$notifications = $this->createMock(IManager::class);
		$notifications->expects($this->never())->method('createNotification');
		$notifications->expects($this->never())->method('markProcessed');
		$notifier = $this->createMock(NotificationRulesInterface::class);
		$notifier->expects($this->once())->method('notifyTransition');

		(new TaskNotificationListener($notifier, $notifications, new NullLogger()))
			->handle(new TaskTransitionedEvent($task, 'approver', 'active', null));
	}
}
