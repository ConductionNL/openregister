<?php
/**
 * NotificationRules: fire notification rules behind one port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleDispatcherInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TaskTransitionNotifierInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;

/**
 * Hands each call, unchanged, to the annotation rule dispatcher or the task
 * transition notifier.
 *
 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
 */
final class NotificationRules implements NotificationRulesInterface {

	/**
	 * Constructor.
	 *
	 * @param NotificationRuleDispatcherInterface $dispatcher The annotation rule dispatcher.
	 * @param TaskTransitionNotifierInterface     $tasks      The task transition notifier.
	 */
	public function __construct(
		private readonly NotificationRuleDispatcherInterface $dispatcher,
		private readonly TaskTransitionNotifierInterface $tasks,
	) {
	}//end __construct()

	/**
	 * Fire the rules of the object's schema that match the trigger.
	 *
	 * @param ObjectEntity         $object  The object the event happened on.
	 * @param string               $trigger The trigger.
	 * @param array<string, mixed> $context Trigger-specific extras.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
	 */
	#[\Override]
	public function dispatch(ObjectEntity $object, string $trigger, array $context=[]): void {
		$this->dispatcher->dispatch(object: $object, trigger: $trigger, context: $context);
	}//end dispatch()

	/**
	 * Fire the rules of a schema the caller already resolved.
	 *
	 * @param ObjectEntity         $object  The object the event happened on.
	 * @param string               $trigger The trigger.
	 * @param array<string, mixed> $context Trigger-specific extras.
	 * @param Schema               $schema  Pre-resolved schema carrying the rules.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
	 */
	#[\Override]
	public function dispatchWithSchema(ObjectEntity $object, string $trigger, array $context, Schema $schema): void {
		$this->dispatcher->dispatchWithSchema(object: $object, trigger: $trigger, context: $context, schema: $schema);
	}//end dispatchWithSchema()

	/**
	 * Notify a task lifecycle transition.
	 *
	 * @param TaskInterface    $task   The task.
	 * @param TransitionNotice $notice The payload fields and the rule context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	#[\Override]
	public function notifyTransition(TaskInterface $task, TransitionNotice $notice): void {
		$this->tasks->notifyTransition(task: $task, notice: $notice);
	}//end notifyTransition()
}//end class
