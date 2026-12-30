<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunEvents;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use PHPUnit\Framework\TestCase;

/**
 * A flow or one run of it declares `suppressEvents`; the run's steps then write quietly.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
 */
class FlowRunEventsTest extends TestCase {

	/**
	 * A flow document whose trigger step carries the given config.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return array<string, mixed>
	 */
	private function flow(array $config): array {
		return [
			'nodes' => [
				['id' => 'trigger', 'type' => 'openregister.trigger-schedule', 'config' => $config],
				['id' => 'write', 'type' => 'openregister.object-write', 'config' => []],
			],
		];
	}//end flow()

	/**
	 * Dispatch one step whose node creates an object event, and return that event.
	 *
	 * @param array<string, mixed> $context The node context.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function writeThroughDispatcher(array $context): ObjectCreatedEvent {
		$made = null;
		$node = $this->createMock(originalClassName: ICallFlowNode::class);
		$node->method('execute')->willReturnCallback(
			static function (FlowNodeCall $call) use (&$made): array {
				$made = new ObjectCreatedEvent(object: new ObjectEntity());

				return $call->items;
			}
		);

		$registry = $this->createMock(originalClassName: FlowNodeRegistry::class);
		$registry->method('get')->willReturn($node);

		(new RegistryStepDispatcher(registry: $registry))->dispatch(['id' => 'write', 'type' => 'test.node'], [], $context);

		$this->assertInstanceOf(expected: ObjectCreatedEvent::class, actual: $made);

		return $made;
	}//end writeThroughDispatcher()

	public function testAFlowWhoseTriggerDeclaresItWritesQuietly(): void {
		$context = [FlowToken::CONTEXT_KEY => new FlowToken()];
		(new FlowRunEvents())->seed(context: $context, flow: $this->flow(config: ['cron' => '0 3 * * 0', 'suppressEvents' => true]));

		$this->assertTrue(condition: (new FlowRunEvents())->suppressed(context: $context));
		$this->assertTrue(condition: $this->writeThroughDispatcher(context: $context)->isQuiet());
		$this->assertFalse(condition: (new QuietWrites())->active(), message: 'the scope closes with the step');
	}

	public function testARunStartedWithTheFlagWritesQuietly(): void {
		$context = [FlowToken::CONTEXT_KEY => new FlowToken(), 'suppressEvents' => true];
		(new FlowRunEvents())->seed(context: $context, flow: $this->flow(config: ['cron' => '*/15 * * * *']));

		$this->assertTrue(condition: $context[FlowToken::CONTEXT_KEY]->get(key: FlowRunEvents::KEY));
		$this->assertTrue(condition: $this->writeThroughDispatcher(context: $context)->isQuiet());
	}

	public function testAFlowWithoutTheDeclarationNotifies(): void {
		$context = [FlowToken::CONTEXT_KEY => new FlowToken()];
		(new FlowRunEvents())->seed(context: $context, flow: $this->flow(config: ['cron' => '*/15 * * * *']));

		$this->assertFalse(condition: (new FlowRunEvents())->suppressed(context: $context));
		$this->assertFalse(condition: $this->writeThroughDispatcher(context: $context)->isQuiet());
	}

	public function testOnlyATriggerStepDeclaresIt(): void {
		$flow = ['nodes' => [['id' => 'write', 'type' => 'openregister.object-write', 'config' => ['suppressEvents' => true]]]];

		$this->assertFalse(condition: (new FlowRunEvents())->declaredBy(flow: $flow));
	}

	public function testASubFlowRunInheritsTheFlagFromItsParent(): void {
		$parentToken = new FlowToken();
		$parentContext = [FlowToken::CONTEXT_KEY => $parentToken];
		(new FlowRunEvents())->seed(context: $parentContext, flow: $this->flow(config: ['suppressEvents' => true]));

		// The child's stored context, as the sub-flow step seeds it from the parent run.
		$child = (new SubFlowRun(target: new SubFlowTarget(flow: [], flowId: 'jira-issue-upsert', stack: []), config: [], context: $parentContext))->withChildToken(context: []);

		// The child flow's own (manual) trigger declares nothing, and the flag survives.
		$childContext = [FlowToken::CONTEXT_KEY => FlowToken::fromArray($child[FlowToken::CONTEXT_KEY])];
		(new FlowRunEvents())->seed(context: $childContext, flow: ['nodes' => [['type' => 'openregister.trigger-manual', 'config' => []]]]);

		$this->assertTrue(condition: (new FlowRunEvents())->suppressed(context: $childContext));
	}
}
