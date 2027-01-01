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

	/**
	 * @spec openspec/specs/flow-actions/spec.md#requirement-a-step-without-an-agent-performer-asks-nobody
	 */
	public function testAStepWithoutAnAgentAsksNobody(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->never())->method('dispatchTyped');

		(new UserTaskAgentRequest($events))->ask(new UserTaskStep([], ['assignee' => 'alice']), $this->task());
	}//end testAStepWithoutAnAgentAsksNobody()

	/**
	 * @spec openspec/specs/flow-actions/spec.md#requirement-a-missing-dispatcher-never-blocks-the-step
	 */
	public function testWithoutADispatcherNothingIsAsked(): void {
		(new UserTaskAgentRequest())->ask(new UserTaskStep([], ['assignee' => ['type' => 'agent', 'id' => 'bot']]), $this->task());

		$this->addToAssertionCount(1);
	}//end testWithoutADispatcherNothingIsAsked()
	/**
	 * @spec openspec/specs/flow-actions/spec.md#requirement-a-user-task-step-with-an-agent-performer-dispatches-a-typed-cross-app-event
	 */
	public function testEveryStepSettingReachesTheEvent(): void {
		$seen   = null;
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (AgentRunRequestedEvent $e) use (&$seen): void {
				$seen = $e;
			}
		);

		(new UserTaskAgentRequest($events))->ask(
			new UserTaskStep(
				[],
				[
					'assignee'         => ['type' => 'agent', 'id' => 'bot-9'],
					'subjectRegister'  => ' reg ',
					'subjectSchema'    => ' sch ',
					'skill'            => 'review',
					'prompt'           => ' Do it ',
					'title'            => 'Ignored title',
					'outcomeKey'       => ' verdict ',
					'requiresApproval' => 1,
					'mode'             => ' chat ',
				],
				['flowName' => ' Intake ']
			),
			$this->task()
		);

		$this->assertSame('bot-9', $seen->getAgent());
		$this->assertSame('reg', $seen->getSubjectRegister());
		$this->assertSame('sch', $seen->getSubjectSchema());
		$this->assertSame('task-7', $seen->getSubjectUuid());
		$this->assertSame('review', $seen->getSkill());
		$this->assertSame('Do it', $seen->getPrompt());
		$this->assertSame('verdict', $seen->getResultField());
		$this->assertTrue($seen->isRequiresApproval());
		$this->assertSame('chat', $seen->getMode());
		$this->assertSame('Intake', $seen->getFlowName());
	}//end testEveryStepSettingReachesTheEvent()

	/**
	 * @spec openspec/specs/flow-actions/spec.md#requirement-a-user-task-step-with-an-agent-performer-dispatches-a-typed-cross-app-event
	 */
	public function testUnsetSettingsTakeTheirDefaults(): void {
		$seen   = null;
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (AgentRunRequestedEvent $e) use (&$seen): void {
				$seen = $e;
			}
		);

		(new UserTaskAgentRequest($events))->ask(
			new UserTaskStep([], ['assignee' => ['type' => 'agent', 'id' => 'bot']]),
			$this->task()
		);

		$this->assertSame('', $seen->getSubjectRegister());
		$this->assertSame('', $seen->getSubjectSchema());
		$this->assertNull($seen->getSkill());
		$this->assertSame('', $seen->getPrompt());
		$this->assertSame('', $seen->getResultField());
		$this->assertFalse($seen->isRequiresApproval());
		$this->assertSame('task', $seen->getMode());
		$this->assertSame('', $seen->getFlowName());
	}//end testUnsetSettingsTakeTheirDefaults()
}//end class
