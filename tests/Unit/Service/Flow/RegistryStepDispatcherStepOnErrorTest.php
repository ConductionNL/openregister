<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * The step's `onError` lives on the step, one level above `config`; the
 * dispatcher hands it to the node as `context['stepOnError']`, so a node that
 * can isolate a failing item (object-write) knows the step tolerates it.
 */
class RegistryStepDispatcherStepOnErrorTest extends TestCase {

	/**
	 * The context the node is called with for one step.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return array<string, mixed> The node's context.
	 */
	private function contextFor(array $step): array {
		$seen = [];
		$node = $this->createMock(ICallFlowNode::class);
		$node->method('execute')->willReturnCallback(
			static function (FlowNodeCall $call) use (&$seen): array {
				$seen = $call->context;

				return $call->items;
			}
		);

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($node);

		(new RegistryStepDispatcher(registry: $registry))->dispatch($step, [], ['runAs' => 'alice']);

		return $seen;
	}//end contextFor()

	public function testTheStepsOnErrorReachesTheNode(): void {
		$context = $this->contextFor(['id' => 'write', 'type' => 'test.node', 'onError' => 'continue']);

		$this->assertSame('continue', $context['stepOnError']);
		$this->assertSame('alice', $context['runAs']);
	}//end testTheStepsOnErrorReachesTheNode()

	public function testAStepWithoutOnErrorHandsTheNodeNull(): void {
		$context = $this->contextFor(['id' => 'write', 'type' => 'test.node']);

		$this->assertArrayHasKey('stepOnError', $context);
		$this->assertNull($context['stepOnError']);
	}//end testAStepWithoutOnErrorHandsTheNodeNull()
}//end class
