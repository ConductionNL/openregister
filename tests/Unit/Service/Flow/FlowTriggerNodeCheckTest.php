<?php

/**
 * Unit tests for FlowTriggerNodeCheck: resolving a trigger node and its own config check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;


use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowTriggerNodeCheck;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidationRun;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowTriggerNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWhileDisabledInterface;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The node half of saving a trigger, on its own.
 */
final class FlowTriggerNodeCheckTest extends TestCase {

	/**
	 * A registry holding one node under one type.
	 *
	 * @param string $type The type.
	 * @param object $node The node.
	 *
	 * @return object The registry.
	 */
	private function registry(string $type, object $node): object {
		return new class ($type, $node) {

			/**
			 * Constructor.
			 *
			 * @param string $type The type.
			 * @param object $node The node.
			 */
			public function __construct(private readonly string $type, private readonly object $node) {
			}//end __construct()

			/**
			 * The node for a type.
			 *
			 * @param string $type The type.
			 *
			 * @return object The node.
			 *
			 * @throws UnexpectedValueException For an unknown type.
			 */
			public function get(string $type): object {
				if ($type !== $this->type) {
					throw new UnexpectedValueException('unknown');
				}

				return $this->node;
			}//end get()
		};
	}//end registry()

	/**
	 * A trigger node's accepted config comes back; a non-array config reaches it as an empty one.
	 *
	 * @return void
	 */
	public function testATriggerNodesAcceptedConfigIsReturned(): void {
		$trigger = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowTriggerNode::class]);
		$trigger->expects($this->exactly(2))->method('validateConfig');
		$check = new FlowTriggerNodeCheck();

		$this->assertSame(['cron' => '* * * * *'], $check->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('t', $trigger), savedBy: null, enabled: true), node: ['type' => 't', 'config' => ['cron' => '* * * * *']]));
		$this->assertSame([], $check->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('t', $trigger), savedBy: null, enabled: true), node: ['type' => ' t ', 'config' => 'x']));
	}//end testATriggerNodesAcceptedConfigIsReturned()

	/**
	 * A trigger node's refusal propagates.
	 *
	 * @return void
	 */
	public function testATriggerNodesRefusalPropagates(): void {
		$trigger = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowTriggerNode::class]);
		$trigger->method('validateConfig')->willThrowException(new InvalidArgumentException('needs a cron'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('needs a cron');
		(new FlowTriggerNodeCheck())->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('t', $trigger), savedBy: null, enabled: true), node: ['type' => 't']);
	}//end testATriggerNodesRefusalPropagates()

	/**
	 * A disabled flow asks the node's while-disabled check instead.
	 *
	 * @return void
	 */
	public function testADisabledFlowUsesTheWhileDisabledCheck(): void {
		$trigger = $this->createMockForIntersectionOfInterfaces([TriggerWhileDisabledInterface::class, IFlowTriggerNode::class]);
		$trigger->expects($this->once())->method('validateConfigWhileDisabled')->with(['cron' => '']);
		$trigger->expects($this->never())->method('validateConfig');

		$this->assertSame(['cron' => ''], (new FlowTriggerNodeCheck())->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('t', $trigger), savedBy: null, enabled: false), node: ['type' => 't', 'config' => ['cron' => '']]));
	}//end testADisabledFlowUsesTheWhileDisabledCheck()

	/**
	 * A step node, an unknown type and a node without a type are not checked.
	 *
	 * @return void
	 */
	public function testNodesThatAreNotResolvableTriggersAreSkipped(): void {
		$step = $this->createMock(IFlowNode::class);
		$step->expects($this->never())->method('validateConfig');
		$check = new FlowTriggerNodeCheck();

		$this->assertNull($check->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('s', $step), savedBy: null, enabled: true), node: ['type' => 's']));
		$this->assertNull($check->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('s', $step), savedBy: null, enabled: true), node: ['type' => 'other']));
		$this->assertNull($check->checkedConfigOf(run: new FlowTriggerValidationRun(registry: $this->registry('s', $step), savedBy: null, enabled: true), node: []));
	}//end testNodesThatAreNotResolvableTriggersAreSkipped()
}//end class
