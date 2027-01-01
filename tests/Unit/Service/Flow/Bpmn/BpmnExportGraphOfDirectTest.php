<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportGraphBuilder;
use PHPUnit\Framework\TestCase;

/**
 * BpmnExportGraphBuilder::graphOf called directly: the graph of a flow keeps its array
 * nodes, the edges between known nodes (each given an id), a box per node at its position
 * and a route per edge between the box centres; the process id is an XML name.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class BpmnExportGraphOfDirectTest extends TestCase {

	private static function flow(array $nodes, array $edges): Flow {
		$flow = new Flow();
		$flow->setUuid('1f-uuid');
		$flow->setName('Intake');
		$flow->setNodes($nodes);
		$flow->setEdges($edges);
		return $flow;
	}//end flow()

	public function testTheGraphOfAFlow(): void {
		$start = ['id' => 'start', 'type' => 'openregister.trigger.manual', 'position' => ['x' => 0, 'y' => 0]];
		$set   = ['id' => 'set', 'type' => 'openregister.set-fields', 'position' => ['x' => 200, 'y' => 40]];

		$graph = (new BpmnExportGraphBuilder())->graphOf(self::flow(
			[$start, 'not a node', $set],
			[['from' => 'start', 'to' => 'set'], ['from' => 'start', 'to' => 'ghost'], 'not an edge']
		));

		$this->assertSame('id_1f-uuid', $graph->id);
		$this->assertSame('Intake', $graph->name);
		$this->assertSame([$start, $set], $graph->nodes);
		$this->assertSame([['from' => 'start', 'to' => 'set', 'id' => 'edge-0']], $graph->edges);
		$this->assertSame([['id' => 'start', 'x' => 0, 'y' => 0], ['id' => 'set', 'x' => 200, 'y' => 40]], $graph->boxes);
		$this->assertSame([['id' => 'edge-0', 'from' => [50, 40], 'to' => [250, 80]]], $graph->routes);
	}//end testTheGraphOfAFlow()

	public function testAFlowWithoutNodesOrANameIsAnEmptyGraph(): void {
		$flow = self::flow([], []);
		$flow->setName(null);
		$graph = (new BpmnExportGraphBuilder())->graphOf($flow);

		$this->assertSame('', $graph->name);
		$this->assertSame([], $graph->nodes);
		$this->assertSame([], $graph->edges);
		$this->assertSame([], $graph->boxes);
		$this->assertSame([], $graph->routes);
	}//end testAFlowWithoutNodesOrANameIsAnEmptyGraph()
}//end class
