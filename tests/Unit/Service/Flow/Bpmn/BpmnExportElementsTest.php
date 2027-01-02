<?php

/**
 * BpmnExportElements: the nodes and edges the exporter writes as process elements.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use Error;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps its nodes and edges exactly as given, in order, and cannot be changed afterwards.
 */
#[CoversClass(BpmnExportElements::class)]
final class BpmnExportElementsTest extends TestCase {

	/**
	 * The nodes and the attached edges come back as given, in order.
	 *
	 * @return void
	 */
	public function testItHoldsTheNodesAndTheEdgesAsGiven(): void {
		$nodes = [['id' => 'start', 'type' => 'trigger'], ['id' => 'end', 'type' => 'end']];
		$edges = [['id' => 'start-end', 'from' => 'start', 'to' => 'end']];

		$elements = new BpmnExportElements(nodes: $nodes, edges: $edges);

		$this->assertSame(expected: $nodes, actual: $elements->nodes);
		$this->assertSame(expected: $edges, actual: $elements->edges);
	}//end testItHoldsTheNodesAndTheEdgesAsGiven()

	/**
	 * A flow with no nodes and no edges gives an empty bundle.
	 *
	 * @return void
	 */
	public function testAnEmptyFlowGivesAnEmptyBundle(): void {
		$elements = new BpmnExportElements(nodes: [], edges: []);

		$this->assertSame(expected: [], actual: $elements->nodes);
		$this->assertSame(expected: [], actual: $elements->edges);
	}//end testAnEmptyFlowGivesAnEmptyBundle()

	/**
	 * The bundle cannot be changed after it is built.
	 *
	 * @return void
	 */
	public function testTheBundleCannotBeChangedAfterConstruction(): void {
		$elements = new BpmnExportElements(nodes: [], edges: []);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$elements->nodes = [['id' => 'late']];
	}//end testTheBundleCannotBeChangedAfterConstruction()
}//end class
