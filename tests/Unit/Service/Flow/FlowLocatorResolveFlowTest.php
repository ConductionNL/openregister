<?php

/**
 * Tests: FlowLocator resolves flows from the flow table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * What resolveFlow() and flowsForEvent() answer for the flow table.
 *
 * @spec openspec/changes/flow-native-store-spec/specs/flow-native-store/spec.md
 */
#[CoversClass(FlowLocator::class)]
#[UsesClass(FlowLocatorStores::class)]
#[UsesClass(Flow::class)]
#[UsesClass(RegisterSchemaRef::class)]
final class FlowLocatorResolveFlowTest extends TestCase {

	/**
	 * A locator over the given flow mapper and trigger mapper.
	 *
	 * @param FlowMapper        $mapper  The flow table.
	 * @param FlowTriggerMapper $trigger The trigger index.
	 *
	 * @return FlowLocator
	 */
	private function locator(FlowMapper $mapper, FlowTriggerMapper $trigger): FlowLocator {
		return new FlowLocator(
			stores: new FlowLocatorStores(mapper: $mapper, triggerMapper: $trigger, versions: $this->createMock(originalClassName: FlowVersionMapper::class)),
			container: $this->createMock(originalClassName: ContainerInterface::class),
			logger: new NullLogger()
		);
	}//end locator()

	/**
	 * A stored flow resolves to its document.
	 *
	 * @return void
	 */
	public function testAStoredFlowResolvesToItsDocument(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('Welcome');
		$flow->setNodes([['id' => 'a']]);
		$flow->setEdges([['from' => 'a', 'to' => 'b']]);
		$flow->setLimits(['maxNodes' => 50]);

		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->method('findByUuid')->with('flow-1')->willReturn($flow);

		$document = $this->locator(mapper: $mapper, trigger: $this->createMock(originalClassName: FlowTriggerMapper::class))->resolveFlow('flow-1');

		$this->assertSame(expected: 'flow-1', actual: $document['id']);
		$this->assertSame(expected: 'Welcome', actual: $document['name']);
		$this->assertSame(expected: [['id' => 'a']], actual: $document['nodes']);
		$this->assertSame(expected: [['from' => 'a', 'to' => 'b']], actual: $document['edges']);
		$this->assertSame(expected: ['maxNodes' => 50], actual: $document['limits']);
	}//end testAStoredFlowResolvesToItsDocument()

	/**
	 * An id that no flow row carries resolves to null without an error.
	 *
	 * @return void
	 */
	public function testAnIdThatIsNotAStoredFlowResolvesToNull(): void {
		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->method('findByUuid')->willThrowException(new DoesNotExistException('no such flow'));

		$this->assertNull(actual: $this->locator(mapper: $mapper, trigger: $this->createMock(originalClassName: FlowTriggerMapper::class))->resolveFlow('object-uuid'));
	}//end testAnIdThatIsNotAStoredFlowResolvesToNull()

	/**
	 * An event no flow is wired to lists nothing.
	 *
	 * @return void
	 */
	public function testAnEventWithNoWiredFlowListsNothing(): void {
		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn([]);
		$trigger = $this->createMock(originalClassName: FlowTriggerMapper::class);
		$trigger->method('flowUuidsSubscribedTo')->willReturn([]);
		$trigger->method('representedFlowUuids')->willReturn([]);

		$this->assertSame(expected: [], actual: $this->locator(mapper: $mapper, trigger: $trigger)->flowsForEvent('object.created', new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testAnEventWithNoWiredFlowListsNothing()
}//end class
