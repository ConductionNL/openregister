<?php

/**
 * Pins how an end node marked as an error travels through BPMN.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnImporter;
use PHPUnit\Framework\TestCase;

/**
 * An end node with `config.error` is an error end event, and comes back as one.
 */
class FlowBpmnErrorEndEventTest extends TestCase {

	/**
	 * A flow with a failing end, a plain end and an end with `error: false`.
	 *
	 * @return Flow The flow.
	 */
	private function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('7f1e2a10-0000-4000-8000-000000000002');
		$flow->setName('Failing paths');
		$flow->setNodes(
			[
				['id' => 'start', 'name' => 'Start', 'type' => 'openregister.trigger-manual'],
				['id' => 'failed', 'name' => 'Failed', 'type' => 'openregister.end', 'config' => ['error' => true]],
				['id' => 'plain', 'name' => 'Plain', 'type' => 'openregister.end'],
				['id' => 'calm', 'name' => 'Calm', 'type' => 'openregister.end', 'config' => ['error' => false]],
			]
		);
		$flow->setEdges(
			[
				['id' => 'e1', 'from' => 'start', 'to' => 'failed'],
				['id' => 'e2', 'from' => 'start', 'to' => 'plain'],
				['id' => 'e3', 'from' => 'start', 'to' => 'calm'],
			]
		);

		return $flow;
	}//end flow()

	/**
	 * The export, validated by the exporter against the BPMN schema.
	 *
	 * @return string The XML.
	 */
	private function exported(): string {
		$exporter = new FlowBpmnExporter(vocabulary: new BpmnVocabulary(), validator: new BpmnSchemaValidator());

		return $exporter->export(flow: $this->flow());
	}//end exported()

	/**
	 * How many error definitions an end event of this id carries.
	 *
	 * @param string $xml The document.
	 * @param string $id  The node id.
	 *
	 * @return int The count.
	 */
	private function errorDefinitions(string $xml, string $id): int {
		$document = new DOMDocument();
		$document->loadXML($xml);
		$xpath = new DOMXPath($document);
		$xpath->registerNamespace('bpmn', FlowBpmnExporter::NS_BPMN);

		return $xpath->query('//bpmn:endEvent[@id="' . $id . '"]/bpmn:errorEventDefinition')->length;
	}//end errorDefinitions()

	/**
	 * A failing end is an end event with an error definition.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-a-failing-end-is-an-error-end-event
	 *
	 * @return void
	 */
	public function testAFailingEndIsAnErrorEndEvent(): void {
		$this->assertSame(expected: 1, actual: $this->errorDefinitions(xml: $this->exported(), id: 'failed'));
	}//end testAFailingEndIsAnErrorEndEvent()

	/**
	 * A plain end, with no flag or a false one, stays a plain end event.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-a-plain-end-stays-plain
	 *
	 * @return void
	 */
	public function testAPlainEndStaysPlain(): void {
		$xml = $this->exported();
		$this->assertSame(expected: 0, actual: $this->errorDefinitions(xml: $xml, id: 'plain'));
		$this->assertSame(expected: 0, actual: $this->errorDefinitions(xml: $xml, id: 'calm'));
	}//end testAPlainEndStaysPlain()

	/**
	 * The error end event imports back as a failing end, also without our config extension.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md#scenario-an-error-end-event-imports-back-as-a-failing-end
	 *
	 * @return void
	 */
	public function testAnErrorEndEventImportsAsAFailingEnd(): void {
		$importer = new FlowBpmnImporter(vocabulary: new BpmnVocabulary(), validator: new BpmnSchemaValidator());
		$byId = [];
		foreach ($importer->import(xml: $this->exported())['flow']['nodes'] as $node) {
			$byId[$node['id']] = $node;
		}

		$this->assertSame(expected: 'openregister.end', actual: $byId['failed']['type']);
		$this->assertTrue(condition: $byId['failed']['config']['error']);
		$this->assertArrayNotHasKey(key: 'error', array: $byId['plain']['config'] ?? []);

		// A foreign file: the same element with no openregister extension elements.
		$foreign = preg_replace('#<bpmn:extensionElements>.*?</bpmn:extensionElements>#s', '', $this->exported());
		$nodes = $importer->import(xml: (string)$foreign)['flow']['nodes'];
		$ends = array_values(array_filter($nodes, static fn (array $node): bool => ($node['id'] ?? '') === 'failed'));
		$this->assertTrue(condition: $ends[0]['config']['error']);
		$this->assertSame(expected: 'openregister.end', actual: $ends[0]['type']);
	}//end testAnErrorEndEventImportsAsAFailingEnd()

}//end class
