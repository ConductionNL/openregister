<?php

/**
 * The spec's round-trip scenario: trigger, switch, join, sub-flow and end, validated and read back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-an-exported-flow-validates-and-round-trips
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use DOMDocument;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnImporter;
use PHPUnit\Framework\TestCase;

/**
 * Exports the scenario's flow, validates the XML against the vendored BPMN 2.0 XSD, and imports it back.
 */
class FlowBpmnScenarioRoundTripTest extends TestCase {

	/**
	 * The flow the scenario names: a trigger, a switch, a join, a sub-flow and an end.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('7f1e2a10-0000-4000-8000-000000000042');
		$flow->setName('Aanvraag beoordelen');
		$flow->setNodes(
			[
				['id' => 'start', 'name' => 'Start', 'type' => 'openregister.trigger-manual', 'position' => ['x' => 0, 'y' => 100]],
				['id' => 'kies', 'name' => 'Kies', 'type' => 'openregister.switch', 'position' => ['x' => 200, 'y' => 100]],
				['id' => 'mail', 'name' => 'Stuur mail', 'type' => 'openregister.send-email', 'config' => ['to' => 'a@b.nl'], 'position' => ['x' => 400, 'y' => 0]],
				['id' => 'deel', 'name' => 'Deelflow', 'type' => 'openregister.sub-flow', 'config' => ['flow' => 'beoordeling'], 'position' => ['x' => 400, 'y' => 200]],
				['id' => 'samen', 'name' => 'Samen', 'type' => 'openregister.merge', 'config' => ['join' => true], 'position' => ['x' => 600, 'y' => 100]],
				['id' => 'klaar', 'name' => 'Klaar', 'type' => 'openregister.end', 'position' => ['x' => 800, 'y' => 100]],
			]
		);
		$flow->setEdges(
			[
				['id' => 'e1', 'from' => 'start', 'to' => 'kies'],
				['id' => 'e2', 'from' => 'kies', 'to' => 'mail', 'condition' => 'bedrag > 100'],
				['id' => 'e3', 'from' => 'kies', 'to' => 'deel'],
				['id' => 'e4', 'from' => 'mail', 'to' => 'samen'],
				['id' => 'e5', 'from' => 'deel', 'to' => 'samen'],
				['id' => 'e6', 'from' => 'samen', 'to' => 'klaar'],
			]
		);

		return $flow;
	}//end flow()

	/**
	 * The parts of a node the round trip must keep.
	 *
	 * @param array<int, array<string, mixed>> $nodes The nodes.
	 *
	 * @return array<string, array<string, mixed>> By id: type, config and position.
	 */
	private static function nodeShapes(array $nodes): array {
		$shapes = [];
		foreach ($nodes as $node) {
			$shapes[$node['id']] = [
				'type'     => $node['type'],
				'config'   => ($node['config'] ?? []),
				'position' => ($node['position'] ?? null),
			];
		}

		ksort($shapes);
		return $shapes;
	}//end nodeShapes()

	/**
	 * The parts of an edge the round trip must keep.
	 *
	 * @param array<int, array<string, mixed>> $edges The edges.
	 *
	 * @return array<string, array<string, mixed>> By id: from, to and condition.
	 */
	private static function edgeShapes(array $edges): array {
		$shapes = [];
		foreach ($edges as $edge) {
			$shapes[$edge['id']] = [
				'from'      => $edge['from'],
				'to'        => $edge['to'],
				'condition' => ($edge['condition'] ?? null),
			];
		}

		ksort($shapes);
		return $shapes;
	}//end edgeShapes()

	/**
	 * The export validates against the XSD, and the import gives back the same nodes, joins and wiring.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-an-exported-flow-validates-and-round-trips
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-diagram-positions-survive-and-absence-is-laid-out
	 */
	public function testTheScenarioFlowValidatesAndComesBackTheSame(): void {
		$vocabulary = new BpmnVocabulary();
		$validator  = new BpmnSchemaValidator();
		$original   = self::flow();

		$xml = (new FlowBpmnExporter(vocabulary: $vocabulary, validator: $validator))->export(flow: $original);

		$document = new DOMDocument();
		$this->assertTrue($document->loadXML($xml));
		$this->assertNull($validator->firstViolation(document: $document), 'the exported file must validate against the BPMN 2.0 XSD');
		$this->assertStringContainsString('callActivity', $xml, 'the sub-flow travels as a call activity');

		$result = (new FlowBpmnImporter(vocabulary: $vocabulary, validator: $validator))->import(xml: $xml);

		$this->assertSame(self::nodeShapes(nodes: $original->getNodes()), self::nodeShapes(nodes: $result['flow']['nodes']));
		$this->assertSame(self::edgeShapes(edges: $original->getEdges()), self::edgeShapes(edges: $result['flow']['edges']));
		$this->assertFalse($result['report']->lostSomething());
	}//end testTheScenarioFlowValidatesAndComesBackTheSame()
}//end class
