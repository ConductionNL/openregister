<?php

/**
 * Scenarios of the flow-native-store spec: a stored flow resolves, a non-flow id does not, and an unreadable store lists no flows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The flow store answers with a flow's graph, and its absence is an empty answer, not an error.
 *
 * @spec openspec/specs/flow-native-store/spec.md
 */
#[CoversClass(FlowLocator::class)]
final class FlowNativeStoreScenariosTest extends TestCase {

	/**
	 * Build the locator over the given flow mapper, with an empty trigger index.
	 *
	 * @param FlowMapper $mapper The flow store.
	 *
	 * @return FlowLocator The locator.
	 */
	private function locator(FlowMapper $mapper): FlowLocator {
		$stores = new FlowLocatorStores(
			mapper: $mapper,
			triggerMapper: $this->createMock(originalClassName: FlowTriggerMapper::class),
			versions: $this->createMock(originalClassName: FlowVersionMapper::class)
		);

		return new FlowLocator(
			stores: $stores,
			container: new OneServiceContainer(id: ObjectOperationsInterface::class, service: $this->createMock(originalClassName: ObjectService::class)),
			logger: new NullLogger()
		);
	}//end locator()

	/**
	 * Scenario "A flow object resolves": a stored flow with nodes and edges resolves to its flow document.
	 *
	 * @spec openspec/specs/flow-native-store/spec.md#scenario-a-flow-object-resolves
	 *
	 * @return void
	 */
	public function testAStoredFlowResolvesToItsNodesAndEdges(): void {
		$nodes = [
			['id' => 'start', 'type' => 'openregister.trigger'],
			['id' => 'write', 'type' => 'openregister.set-fields'],
		];
		$edges = [['source' => 'start', 'target' => 'write']];

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('Intake');
		$flow->setOwner('alice');
		$flow->setNodes($nodes);
		$flow->setEdges($edges);

		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->expects($this->once())->method('findByUuid')->with('flow-1')->willReturn($flow);

		$document = $this->locator(mapper: $mapper)->resolveFlow(flowId: 'flow-1');

		$this->assertIsArray(actual: $document);
		$this->assertSame(expected: 'flow-1', actual: $document['id']);
		$this->assertSame(expected: $nodes, actual: $document['nodes']);
		$this->assertSame(expected: $edges, actual: $document['edges']);
	}//end testAStoredFlowResolvesToItsNodesAndEdges()

	/**
	 * Scenario "A non-flow object is not a flow": an id the flow store holds no flow row for resolves to null, and asking again still does.
	 *
	 * @spec openspec/specs/flow-native-store/spec.md#scenario-a-non-flow-object-is-not-a-flow
	 *
	 * @return void
	 */
	public function testAnObjectThatIsNotAFlowResolvesToNull(): void {
		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->expects($this->once())->method('findByUuid')->with('object-1')->willThrowException(new DoesNotExistException(msg: 'no such flow'));

		$locator = $this->locator(mapper: $mapper);

		$this->assertNull(actual: $locator->resolveFlow(flowId: 'object-1'));
		$this->assertNull(actual: $locator->resolveFlow(flowId: 'object-1'));
	}//end testAnObjectThatIsNotAFlowResolvesToNull()

	/**
	 * Scenario "No flow store, no triggers": when the store cannot be read, listing flows for an event is empty and raises nothing.
	 *
	 * @spec openspec/specs/flow-native-store/spec.md#scenario-no-flow-store-no-triggers
	 *
	 * @return void
	 */
	public function testWithoutAFlowStoreAnEventListsNoFlows(): void {
		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->method('findByTrigger')->willThrowException(new RuntimeException(message: 'Table oc_openregister_flows does not exist'));

		$flows = $this->locator(mapper: $mapper)->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's'));

		$this->assertSame(expected: [], actual: $flows);
	}//end testWithoutAFlowStoreAnEventListsNoFlows()
}//end class
