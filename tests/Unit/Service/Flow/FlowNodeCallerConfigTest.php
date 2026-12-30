<?php

/**
 * FlowNodeCallerConfig: the step a direct-invoke run names, and the caller's config it accepts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowNodeCallerConfig;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only the keys a node declares (its config keys, else its config form) are
 * taken from the caller; a node that declares none takes nothing.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallerConfig::class)]
final class FlowNodeCallerConfigTest extends TestCase {

	/**
	 * @var FlowNodeRegistryInterface&MockObject
	 */
	private $registry;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The class under test.
	 *
	 * @var FlowNodeCallerConfig
	 */
	private FlowNodeCallerConfig $config;

	/**
	 * A lookup over a mocked registry.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registry = $this->createMock(FlowNodeRegistryInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->config   = new FlowNodeCallerConfig(registry: $this->registry, logger: $this->logger);
	}//end setUp()

	/**
	 * The step is found by its id; an unknown id finds nothing.
	 *
	 * @return void
	 */
	public function testStepByIdFindsTheNamedNode(): void {
		$graph = ['nodes' => [['id' => 'a', 'type' => 'x'], ['id' => 'b', 'type' => 'y']]];

		$this->assertSame(['id' => 'b', 'type' => 'y'], $this->config->stepById(pinned: $graph, nodeId: 'b'));
		$this->assertNull($this->config->stepById(pinned: $graph, nodeId: 'c'));
		$this->assertNull($this->config->stepById(pinned: [], nodeId: 'a'));
	}//end testStepByIdFindsTheNamedNode()

	/**
	 * A node's declared config keys filter the caller's config, which overlays the step's own.
	 *
	 * @return void
	 */
	public function testDeclaredKeysFilterTheCallersConfig(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigKeys::class]);
		$node->method('configKeys')->willReturn(['to', 'subject']);
		$this->registry->method('get')->with('mail')->willReturn($node);

		$step = $this->config->withCallerConfig(
			step: ['type' => 'mail', 'config' => ['to' => 'a@x', 'body' => 'hi']],
			config: ['to' => 'b@x', 'admin' => true]
		);

		$this->assertSame(['to' => 'b@x', 'body' => 'hi'], $step['config']);
	}//end testDeclaredKeysFilterTheCallersConfig()

	/**
	 * Without config keys, the keys of the node's config form are what it accepts.
	 *
	 * @return void
	 */
	public function testTheConfigFormNamesTheKeysOtherwise(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigForm::class]);
		$node->method('configForm')->willReturn([['key' => 'level'], ['label' => 'no key']]);
		$this->registry->method('get')->willReturn($node);

		$step = $this->config->withCallerConfig(step: ['type' => 'log'], config: ['level' => 'info', 'other' => 1]);

		$this->assertSame(['level' => 'info'], $step['config']);
	}//end testTheConfigFormNamesTheKeysOtherwise()

	/**
	 * A node that declares no keys takes nothing from the caller, and says so in the log.
	 *
	 * @return void
	 */
	public function testANodeThatDeclaresNothingTakesNothing(): void {
		$this->registry->method('get')->willReturn($this->createMock(IFlowNode::class));
		$this->logger->expects($this->once())->method('warning');

		$step = $this->config->withCallerConfig(step: ['type' => 'x', 'config' => ['a' => 1]], config: ['a' => 2]);

		$this->assertSame(['a' => 1], $step['config']);
	}//end testANodeThatDeclaresNothingTakesNothing()

	/**
	 * An unknown step type takes nothing, and an empty caller config leaves the step as it is.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeOrNoConfigLeavesTheStep(): void {
		$this->registry->method('get')->willThrowException(new \RuntimeException('unknown'));

		$this->assertSame(['type' => 'x', 'config' => []], $this->config->withCallerConfig(step: ['type' => 'x'], config: ['a' => 1]));
		$this->assertSame(['type' => 'x'], $this->config->withCallerConfig(step: ['type' => 'x'], config: []));
	}//end testAnUnknownTypeOrNoConfigLeavesTheStep()
}//end class
