<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * A step's own `condition` / `conditionMode` is checked when the flow is
 * saved: a gate that cannot be applied is refused there, not at 03:00.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
 */
class FlowNodePreflightStepConditionTest extends TestCase {

	/**
	 * A preflight that knows `openregister.route`.
	 *
	 * @return FlowNodePreflight
	 */
	private function preflight(): FlowNodePreflight {
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($this->createMock(IFlowNode::class));

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);

		return new FlowNodePreflight($registry, $appManager, $this->createMock(LoggerInterface::class));
	}//end preflight()

	/**
	 * A flow whose one typed node carries the given extra step keys.
	 *
	 * @param array $keys Step-level keys.
	 *
	 * @return array The flow document.
	 */
	private function flowWith(array $keys): array {
		return [
			'name' => 'gated',
			'nodes' => [(['id' => 'a', 'type' => 'openregister.route'] + $keys), ['id' => 'b']],
			'edges' => [['id' => 'e1', 'from' => 'a', 'to' => 'b']],
		];
	}//end flowWith()

	/**
	 * A condition without a mode is refused by the preflight with step-condition-invalid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-condition-without-a-mode-is-refused-at-save
	 */
	public function testAConditionWithoutAModeIsRefused(): void {
		$report = $this->preflight()->inspect(flow: $this->flowWith(['condition' => ['==' => [['var' => 'json.a'], 1]]]));

		$reasons = array_column($report['blocking'], 'reason');
		$this->assertContains(FlowNodePreflight::REASON_STEP_CONDITION_INVALID, $reasons);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('the step condition cannot be applied');
		$this->preflight()->assertRunnable(flow: $this->flowWith(['condition' => ['==' => [['var' => 'json.a'], 1]]]));
	}//end testAConditionWithoutAModeIsRefused()

	public function testAWellFormedConditionPasses(): void {
		$report = $this->preflight()->inspect(
			flow: $this->flowWith(['condition' => ['==' => [['var' => 'json.a'], 1]], 'conditionMode' => 'skip'])
		);

		$this->assertNotContains(FlowNodePreflight::REASON_STEP_CONDITION_INVALID, array_column($report['blocking'], 'reason'));
	}//end testAWellFormedConditionPasses()
}//end class
