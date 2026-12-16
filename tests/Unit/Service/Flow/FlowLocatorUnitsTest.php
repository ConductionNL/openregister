<?php

/**
 * FlowLocator branches its smaller units carry: the schedule node timezone,
 * the flow-document memo and a stale trigger index row.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Characterisation of the FlowLocator helpers split out of its longer methods.
 */
class FlowLocatorUnitsTest extends TestCase {

	/**
	 * The flow store.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $mapper;

	/**
	 * The trigger index.
	 *
	 * @var FlowTriggerMapperInterface&MockObject
	 */
	private FlowTriggerMapperInterface&MockObject $index;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(FlowMapperInterface::class);
		$this->index = $this->createMock(FlowTriggerMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The locator under test.
	 *
	 * @return FlowLocator
	 */
	private function locator(): FlowLocator {
		return new FlowLocator(
			new FlowLocatorStores($this->mapper, $this->index, $this->createMock(FlowVersionMapperInterface::class)),
			new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectOperationsInterface::class)),
			$this->logger
		);
	}//end locator()

	/**
	 * A dispatchable scheduled flow with the given nodes.
	 *
	 * @param array $nodes The node graph.
	 *
	 * @return Flow
	 */
	private function scheduled(array $nodes): Flow {
		$flow = new Flow();
		$flow->setUuid('s1');
		$flow->setEnabled(true);
		$flow->setOwner('alice');
		$flow->setTrigger('schedule');
		$flow->setCron('0 * * * *');
		$flow->setNodes($nodes);
		return $flow;
	}//end scheduled()

	/**
	 * The first schedule node that names a timezone wins; other nodes, a
	 * non-array config and a blank timezone are passed over.
	 *
	 * @return void
	 */
	public function testTheFirstScheduleNodeNamingATimezoneWins(): void {
		$nodes = [
			'not-a-node',
			['type' => 'openregister.trigger-object', 'config' => ['timezone' => 'Asia/Tokyo']],
			['type' => 'openregister.trigger-schedule', 'config' => 'broken'],
			['type' => 'openregister.trigger-schedule', 'config' => ['timezone' => '   ']],
			['type' => 'openregister.trigger-schedule', 'config' => ['timezone' => ' Europe/Amsterdam ']],
			['type' => 'openregister.trigger-schedule', 'config' => ['timezone' => 'UTC']],
		];
		$this->mapper->method('findScheduled')->willReturn([$this->scheduled($nodes)]);

		$this->assertSame('Europe/Amsterdam', $this->locator()->scheduledFlows()[0]['timezone']);
	}//end testTheFirstScheduleNodeNamingATimezoneWins()

	/**
	 * Schedule nodes that name no timezone leave the server's timezone.
	 *
	 * @return void
	 */
	public function testScheduleNodesWithoutATimezoneLeaveItEmpty(): void {
		$nodes = [['type' => 'openregister.trigger-schedule'], ['type' => 'openregister.trigger-schedule', 'config' => []]];
		$this->mapper->method('findScheduled')->willReturn([$this->scheduled($nodes)]);

		$this->assertSame('', $this->locator()->scheduledFlows()[0]['timezone']);
	}//end testScheduleNodesWithoutATimezoneLeaveItEmpty()

	/**
	 * A flow that cannot be loaded resolves to null once and is not looked up again.
	 *
	 * @return void
	 */
	public function testAnUnloadableFlowIsMemoisedAsNull(): void {
		$this->mapper->expects($this->once())->method('findByUuid')->willThrowException(new RuntimeException('gone'));
		$locator = $this->locator();

		$this->assertNull($locator->resolveFlow('f1'));
		$this->assertNull($locator->resolveFlow('f1'));
	}//end testAnUnloadableFlowIsMemoisedAsNull()

	/**
	 * A loaded flow becomes its document, defaults filled, and is memoised.
	 *
	 * @return void
	 */
	public function testALoadedFlowBecomesItsDocument(): void {
		$flow = new Flow();
		$flow->setUuid('f1');
		$flow->setName('Intake');
		$flow->setOwner('alice');
		$this->mapper->expects($this->once())->method('findByUuid')->with('f1')->willReturn($flow);
		$locator = $this->locator();

		$document = $locator->resolveFlow('f1');

		$this->assertSame('f1', $document['id']);
		$this->assertSame('Intake', $document['name']);
		$this->assertSame([], $document['edges']);
		$this->assertSame('alice', $document['owner']);
		$this->assertSame($document, $locator->resolveFlow('f1'));
	}//end testALoadedFlowBecomesItsDocument()

	/**
	 * A subject reference with an empty part never reaches the object service.
	 *
	 * @return void
	 */
	public function testAnIncompleteSubjectReferenceResolvesToNull(): void {
		$this->assertNull($this->locator()->resolveObject(new ObjectRef(register: '1', schema: '', id: 'o1')));
	}//end testAnIncompleteSubjectReferenceResolvesToNull()

	/**
	 * An index row naming a flow that cannot be loaded is reported and skipped.
	 *
	 * @return void
	 */
	public function testAStaleIndexRowIsReportedAndSkipped(): void {
		$this->index->method('flowUuidsSubscribedTo')->willReturn(['gone']);
		$this->index->method('representedFlowUuids')->willReturn(['gone']);
		$this->mapper->method('findByTrigger')->willReturn([]);
		$this->mapper->method('findByUuid')->willThrowException(new RuntimeException('no row'));
		$this->logger->expects($this->once())
			->method('warning')
			->with('[FlowLocator] Trigger index names flow "gone" which could not be loaded: no row. Its index rows are stale.');

		$this->assertSame([], $this->locator()->flowsForEvent('object.created', new RegisterSchemaRef(register: '1', schema: '2')));
	}//end testAStaleIndexRowIsReportedAndSkipped()

	/**
	 * An unreadable index is reported once and leaves every flow on its columns.
	 *
	 * @return void
	 */
	public function testAnUnreadableIndexFallsBackToColumns(): void {
		$this->index->method('flowUuidsSubscribedTo')->willThrowException(new RuntimeException('no table'));
		$this->mapper->method('findByTrigger')->willReturn([]);
		$this->logger->expects($this->once())
			->method('warning')
			->with('[FlowLocator] Trigger index unreadable for "object.created": no table. Falling back to the flow trigger columns for every flow.');

		$this->assertSame([], $this->locator()->flowsForEvent('object.created', new RegisterSchemaRef(register: '1', schema: '2')));
	}//end testAnUnreadableIndexFallsBackToColumns()
}//end class
