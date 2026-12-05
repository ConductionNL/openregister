<?php

/**
 * An agent performer is asked for its turn by event, and nobody is asked without an agent or a dispatcher.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.


use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Event\AgentRunRequestedEvent;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskAgentRequest;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskStep;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * UserTaskAgentRequest.
 */
class UserTaskAgentRequestTest extends TestCase {

	private function task(): Task {
		$task = new Task();
		$task->setUuid('task-7');
		return $task;
	}//end task()

	public function testTheFirstAgentAssigneeIsAsked(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->with($this->callback(
			static fn (AgentRunRequestedEvent $e): bool => $e->getAgent() === 'bot-1'
				&& $e->getSubjectUuid() === 'task-7'
				&& $e->getPrompt() === 'Check it'
		));

		(new UserTaskAgentRequest($events))->ask(
			new UserTaskStep([], ['assignee' => ['alice', ['type' => 'agent', 'id' => 'bot-1'], ['type' => 'agent', 'id' => 'bot-2']], 'title' => 'Check it']),
			$this->task()
		);
	}//end testTheFirstAgentAssigneeIsAsked()

	public function testAStepWithoutAnAgentAsksNobody(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->never())->method('dispatchTyped');

		(new UserTaskAgentRequest($events))->ask(new UserTaskStep([], ['assignee' => 'alice']), $this->task());
	}//end testAStepWithoutAnAgentAsksNobody()

	public function testWithoutADispatcherNothingIsAsked(): void {
		(new UserTaskAgentRequest())->ask(new UserTaskStep([], ['assignee' => ['type' => 'agent', 'id' => 'bot']]), $this->task());

		$this->addToAssertionCount(1);
	}//end testWithoutADispatcherNothingIsAsked()
}//end class
