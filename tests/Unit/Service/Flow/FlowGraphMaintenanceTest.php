<?php

/**
 * The flow maintenance port reads stored flows as graphs, writes one flow's nodes, and is bound in Processes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowGraphMaintenanceInterface;
use OCA\OpenRegister\Service\Flow\FlowGraphMaintenance;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowGraphMaintenance::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
final class FlowGraphMaintenanceTest extends TestCase {

	/**
	 * A stored flow.
	 *
	 * @param string $uuid Its uuid.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(string $uuid): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setNodes([['id' => 'a', 'type' => 'pass']]);
		$flow->setEdges([['id' => 'a-a', 'from' => 'a', 'to' => 'a']]);
		return $flow;
	}//end flow()

	public function testThePortIsBoundToItsProcessesImplementation(): void {
		$this->assertSame(FlowGraphMaintenance::class, ProcessesServiceBindings::BINDINGS[FlowGraphMaintenanceInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(FlowGraphMaintenance::class, FlowGraphMaintenanceInterface::class));
	}//end testThePortIsBoundToItsProcessesImplementation()

	public function testAPageOfFlowsIsReadAsTheirGraphs(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->once())->method('findAllFlows')
			->with($this->anything(), $this->callback(static fn (ListQuery $query): bool => $query->limit === 2 && $query->offset === 4))
			->willReturn([self::flow('f-1')]);

		$this->assertSame(
			[['uuid' => 'f-1', 'nodes' => [['id' => 'a', 'type' => 'pass']], 'edges' => [['id' => 'a-a', 'from' => 'a', 'to' => 'a']]]],
			(new FlowGraphMaintenance($mapper))->graphs(limit: 2, offset: 4)
		);
	}//end testAPageOfFlowsIsReadAsTheirGraphs()

	public function testAFlowWithoutAGraphReadsAsEmpty(): void {
		$flow = new Flow();
		$flow->setUuid('f-2');
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findAllFlows')->willReturn([$flow]);

		$this->assertSame([['uuid' => 'f-2', 'nodes' => [], 'edges' => []]], (new FlowGraphMaintenance($mapper))->graphs(limit: 1, offset: 0));
	}//end testAFlowWithoutAGraphReadsAsEmpty()

	public function testReplacingNodesWritesOnlyThatFlowsNodes(): void {
		$flow   = self::flow('f-1');
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->with('f-1')->willReturn($flow);
		$mapper->expects($this->once())->method('update')->with($flow)->willReturn($flow);

		(new FlowGraphMaintenance($mapper))->replaceNodes(uuid: 'f-1', nodes: [['id' => 'b', 'type' => 'pass']]);

		$this->assertSame([['id' => 'b', 'type' => 'pass']], $flow->getNodes());
		$this->assertSame([['id' => 'a-a', 'from' => 'a', 'to' => 'a']], $flow->getEdges());
	}//end testReplacingNodesWritesOnlyThatFlowsNodes()

	public function testReplacingTheNodesOfAMissingFlowThrows(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));
		$mapper->expects($this->never())->method('update');

		$this->expectException(DoesNotExistException::class);
		(new FlowGraphMaintenance($mapper))->replaceNodes(uuid: 'gone', nodes: []);
	}//end testReplacingTheNodesOfAMissingFlowThrows()
}//end class
