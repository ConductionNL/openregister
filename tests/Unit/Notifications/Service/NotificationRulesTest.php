<?php

/**
 * NotificationRulesTest: the rules port hands every call to its service, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleDispatcherInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TaskNotificationRulesInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TaskTransitionNotifierInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TransitionNotice;
use OCA\OpenRegister\Notifications\Service\NotificationRules;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each port method reaches exactly one service with the same arguments, and the
 * port's constant is today's literal.
 */
final class NotificationRulesTest extends TestCase {

	private NotificationRuleDispatcherInterface&MockObject $dispatcher;

	private TaskTransitionNotifierInterface&MockObject $tasks;

	private NotificationRules $rules;

	protected function setUp(): void {
		$this->dispatcher = $this->createMock(NotificationRuleDispatcherInterface::class);
		$this->tasks = $this->createMock(TaskTransitionNotifierInterface::class);
		$this->rules = new NotificationRules(dispatcher: $this->dispatcher, tasks: $this->tasks);
	}//end setUp()

	public function testItIsThePort(): void {
		self::assertInstanceOf(NotificationRulesInterface::class, $this->rules);
	}//end testItIsThePort()

	public function testTheWriteBackActionIsTodaysLiteral(): void {
		self::assertSame('write-back-refused', NotificationRulesInterface::ACTION_WRITE_BACK_REFUSED);
		self::assertSame(TaskNotificationRulesInterface::ACTION_WRITE_BACK_REFUSED, NotificationRulesInterface::ACTION_WRITE_BACK_REFUSED);
	}//end testTheWriteBackActionIsTodaysLiteral()

	public function testDispatchAsksTheDispatcher(): void {
		$object = new ObjectEntity();
		$this->dispatcher->expects(self::once())->method('dispatch')->with($object, 'updated', ['action' => 'x']);
		$this->dispatcher->expects(self::never())->method('dispatchWithSchema');
		$this->tasks->expects(self::never())->method('notifyTransition');

		$this->rules->dispatch(object: $object, trigger: 'updated', context: ['action' => 'x']);
	}//end testDispatchAsksTheDispatcher()

	public function testDispatchDefaultsToAnEmptyContext(): void {
		$object = new ObjectEntity();
		$this->dispatcher->expects(self::once())->method('dispatch')->with($object, 'created', []);

		$this->rules->dispatch(object: $object, trigger: 'created');
	}//end testDispatchDefaultsToAnEmptyContext()

	public function testDispatchWithSchemaAsksTheDispatcher(): void {
		$object = new ObjectEntity();
		$schema = new Schema();
		$this->dispatcher->expects(self::once())->method('dispatchWithSchema')->with($object, 'transition', ['to' => 'done'], $schema);
		$this->dispatcher->expects(self::never())->method('dispatch');

		$this->rules->dispatchWithSchema(object: $object, trigger: 'transition', context: ['to' => 'done'], schema: $schema);
	}//end testDispatchWithSchemaAsksTheDispatcher()

	public function testNotifyTransitionAsksTheTaskNotifier(): void {
		$task = $this->createMock(TaskInterface::class);
		$notice = new TransitionNotice(extra: ['a' => 1], context: ['action' => 'completed']);
		$this->tasks->expects(self::once())->method('notifyTransition')->with($task, $notice);
		$this->dispatcher->expects(self::never())->method('dispatch');

		$this->rules->notifyTransition(task: $task, notice: $notice);
	}//end testNotifyTransitionAsksTheTaskNotifier()
}//end class
