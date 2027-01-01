<?php

/**
 * FlowTriggerNodeCheck: a trigger node judges its own config at save time.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * A trigger node: both the marker and the node contract.
 */
interface NodeCheckTriggerNode extends IFlowTriggerNode, IFlowNode {
}

/**
 * A trigger node that judges a disabled flow by its own rule.
 */
interface NodeCheckDisabledTriggerNode extends IFlowTriggerNode, TriggerWhileDisabledInterface {
}

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerNodeCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerValidationRun::class)]
class FlowTriggerNodeCheckTest extends TestCase {

	/**
	 * A registry that answers one type with one node, and refuses the rest.
	 *
	 * @param array<string, mixed> $nodes Node by type.
	 *
	 * @return object
	 */
	private function registry(array $nodes): object {
		return new class($nodes) {
			/**
			 * @param array<string, mixed> $nodes Node by type.
			 */
			public function __construct(private array $nodes) {
			}

			public function get(string $type): mixed {
				if (array_key_exists($type, $this->nodes) === false) {
					throw new UnexpectedValueException('Unknown node type ' . $type);
				}

				return $this->nodes[$type];
			}
		};
	}

	public function testATriggerNodeValidatesItsConfigAndTheConfigIsReturned(): void {
		$node = $this->createMock(NodeCheckTriggerNode::class);
		$node->expects($this->once())->method('validateConfig')->with(['cron' => '* * * * *']);
		$run = new FlowTriggerValidationRun(registry: $this->registry(['schedule' => $node]), savedBy: 'anna', enabled: true);

		$config = (new FlowTriggerNodeCheck())->checkedConfigFor(run: $run, node: ['type' => 'schedule', 'config' => ['cron' => '* * * * *']]);

		$this->assertSame(['cron' => '* * * * *'], $config);
	}

	public function testTheNodesRefusalReachesTheCaller(): void {
		$node = $this->createMock(NodeCheckTriggerNode::class);
		$node->method('validateConfig')->willThrowException(new InvalidArgumentException('cron is missing'));
		$run = new FlowTriggerValidationRun(registry: $this->registry(['schedule' => $node]), savedBy: 'anna', enabled: true);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cron is missing');
		(new FlowTriggerNodeCheck())->checkedConfigFor(run: $run, node: ['type' => 'schedule']);
	}

	public function testADisabledFlowIsJudgedByTheWhileDisabledRule(): void {
		$node = $this->createMock(NodeCheckDisabledTriggerNode::class);
		$node->expects($this->once())->method('validateConfigWhileDisabled')->with([]);
		$node->expects($this->never())->method('validateConfig');
		$run = new FlowTriggerValidationRun(registry: $this->registry(['schedule' => $node]), savedBy: 'anna', enabled: false);

		$this->assertSame([], (new FlowTriggerNodeCheck())->checkedConfigFor(run: $run, node: ['type' => 'schedule']));
	}

	public function testAnUnknownEmptyOrNonTriggerTypeIsNotJudged(): void {
		$plain = $this->createMock(IFlowNode::class);
		$plain->expects($this->never())->method('validateConfig');
		$run = new FlowTriggerValidationRun(registry: $this->registry(['map' => $plain]), savedBy: 'anna', enabled: true);
		$check = new FlowTriggerNodeCheck();

		$this->assertNull($check->checkedConfigFor(run: $run, node: ['type' => 'leaf.unknown']));
		$this->assertNull($check->checkedConfigFor(run: $run, node: ['type' => '  ']));
		$this->assertNull($check->checkedConfigFor(run: $run, node: ['type' => 'map']));
	}

	public function testAConfigThatIsNotAnArrayReadsAsEmpty(): void {
		$check = new FlowTriggerNodeCheck();

		$this->assertSame([], $check->configOf(node: ['config' => 'cron']));
		$this->assertSame([], $check->configOf(node: []));
		$this->assertSame(['a' => 1], $check->configOf(node: ['config' => ['a' => 1]]));
	}
}
