<?php
/**
 * NotificationRulesInterface: fire the notification rules an object or a task carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;

/**
 * Run an object's declared notification rules for a trigger, and notify a task
 * lifecycle transition through the synthetic task rules.
 *
 * The constant is a literal equal to TaskNotificationRulesInterface's (pinned by a unit test).
 *
 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
 */
interface NotificationRulesInterface {

	/**
	 * The task rule action a refused write-back fires.
	 */
	public const ACTION_WRITE_BACK_REFUSED = 'write-back-refused';

	/**
	 * Fire the rules of the object's schema that match the trigger.
	 *
	 * @param ObjectEntity         $object  The object the event happened on.
	 * @param string               $trigger 'created' | 'updated' | 'transition' | 'calculatedChange'.
	 * @param array<string, mixed> $context Trigger-specific extras (e.g. `action`, `from`, `to`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
	 */
	public function dispatch(ObjectEntity $object, string $trigger, array $context = []): void;

	/**
	 * Fire the rules of a schema the caller already resolved.
	 *
	 * @param ObjectEntity         $object  The object (or virtual adapter) the event happened on.
	 * @param string               $trigger 'created' | 'updated' | 'transition' | 'calculatedChange'.
	 * @param array<string, mixed> $context Trigger-specific extras.
	 * @param Schema               $schema  Pre-resolved schema carrying the rules.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-2
	 */
	public function dispatchWithSchema(ObjectEntity $object, string $trigger, array $context, Schema $schema): void;

	/**
	 * Notify a task lifecycle transition.
	 *
	 * @param TaskInterface    $task   The task, presented to the dispatcher as its inbox row.
	 * @param TransitionNotice $notice The payload fields the transition adds and the context the rules match on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	public function notifyTransition(TaskInterface $task, TransitionNotice $notice): void;
}//end interface
