<?php

/**
 * Scenario "An integration is not forced to change model" of the flow-rule-parity spec.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Listener\FlowNodes\DataMappingFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\OutboundFlowNodes;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\FlowStateNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\MapNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Synchronisation, a file write and a mapping are all flow nodes: OpenRegister's own
 * write-file and map steps, and a synchronisation step another app contributes through
 * the same registration event, are served side by side by the node registry.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
#[CoversClass(FlowNodeRegistry::class)]
#[CoversClass(OutboundFlowNodes::class)]
#[CoversClass(DataMappingFlowNodes::class)]
final class FlowRuleParityIntegrationNodesTest extends TestCase {

	/**
	 * A node mock of the given interface answering the given id.
	 *
	 * @param class-string<IFlowNode> $interface The node interface.
	 * @param string                  $id        The node type id.
	 *
	 * @return IFlowNode The node.
	 */
	private function node(string $interface, string $id): IFlowNode {
		$node = $this->createMock(originalClassName: $interface);
		$node->method('getId')->willReturn($id);
		return $node;
	}//end node()

	/**
	 * Scenario "An integration is not forced to change model": the write-file, map and a contributed synchronisation step all resolve.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#scenario-an-integration-is-not-forced-to-change-model
	 *
	 * @return void
	 */
	public function testSynchronisationFileWriteAndMappingAreAllFlowNodes(): void {
		$writeFile = $this->node(interface: WriteFileNodeInterface::class, id: WriteFileNode::TYPE);
		$map       = $this->node(interface: MapNodeInterface::class, id: 'openregister.map');
		$sync      = $this->node(interface: IFlowNode::class, id: 'openconnector.synchronization');

		$ownNodes = array_merge(
			(new OutboundFlowNodes(writeFile: $writeFile))->nodes(),
			(new DataMappingFlowNodes(
				flowState: $this->node(interface: FlowStateNodeInterface::class, id: 'openregister.flow-state'),
				map: $map
			))->nodes()
		);

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($ownNodes, $sync): void {
				if ($event instanceof RegisterFlowNodesEvent === false) {
					return;
				}

				foreach ($ownNodes as $node) {
					$event->registerNode($node);
				}

				// Another app (OpenConnector) contributes its synchronisation step through the same event.
				$event->registerNode($sync);
			}
		);

		$registry = new FlowNodeRegistry(dispatcher: $dispatcher, logger: new NullLogger());

		$this->assertSame(expected: $writeFile, actual: $registry->get(WriteFileNode::TYPE));
		$this->assertSame(expected: $map, actual: $registry->get('openregister.map'));
		$this->assertSame(expected: $sync, actual: $registry->get('openconnector.synchronization'));

		$ids = array_map(static fn (IFlowNode $node): string => $node->getId(), $registry->all());
		$this->assertContains(needle: WriteFileNode::TYPE, haystack: $ids);
		$this->assertContains(needle: 'openregister.map', haystack: $ids);
		$this->assertContains(needle: 'openconnector.synchronization', haystack: $ids);
	}//end testSynchronisationFileWriteAndMappingAreAllFlowNodes()
}//end class
