<?php

/**
 * A stored decision table written out as DMN 1.3 XML.
 *
 * One `definitions` root, one `decision`, one `decisionTable`. Input entries
 * are the evaluator's unary tests, written as they are; output entries are
 * values, written as FEEL literals. The table's own JSON rides in the
 * decision's `extensionElements`, so a file exported here and imported here
 * reproduces the table exactly. Interchange only: nothing here evaluates.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use JsonException;

/**
 * Writes one stored decision table as a DMN 1.3 document.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */
final class DmnExport {

	/**
	 * The DMN 1.3 model namespace.
	 *
	 * @var string
	 */
	public const NS_DMN = 'https://www.omg.org/spec/DMN/20191111/MODEL/';

	/**
	 * The namespace of the round-trip copy in `extensionElements`.
	 *
	 * @var string
	 */
	public const NS_EXTENSION = 'https://www.openregister.app/schema/dmn/1.0';

	/**
	 * The prefix of that namespace.
	 *
	 * @var string
	 */
	public const EXTENSION_PREFIX = 'openregister';

	/**
	 * The DMN document for one stored table.
	 *
	 * @param array<string, mixed> $table The stored table: key, name, hitPolicy, inputs, outputs, rules.
	 *
	 * @return string The DMN 1.3 XML.
	 *
	 * @throws JsonException When the table cannot be encoded for the round-trip copy.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function export(array $table): string {
		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		$decision = $this->decision(root: $this->definitions(doc: $doc, table: $table), table: $table);
		$this->appendRoundTripCopy(decision: $decision, table: $table);
		$this->appendDecisionTable(decision: $decision, table: $table);

		return (string)$doc->saveXML();

	}//end export()

	/**
	 * The `definitions` root of the document, appended to it.
	 *
	 * @param DOMDocument          $doc   The document.
	 * @param array<string, mixed> $table The stored table.
	 *
	 * @return DOMElement The root.
	 */
	private function definitions(DOMDocument $doc, array $table): DOMElement {
		$key  = DmnTableWriter::identifier(value: (string)($table['key'] ?? 'decision'));
		$root = $doc->createElementNS(self::NS_DMN, 'definitions');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:' . self::EXTENSION_PREFIX, self::NS_EXTENSION);
		$root->setAttribute('id', 'definitions-' . $key);
		$root->setAttribute('name', (string)($table['name'] ?? $key));
		$root->setAttribute('namespace', self::NS_EXTENSION . '/' . $key);
		$doc->appendChild($root);

		return $root;

	}//end definitions()

	/**
	 * The `decision` element, with its description when the table has one.
	 *
	 * @param DOMElement           $root  The `definitions` root.
	 * @param array<string, mixed> $table The stored table.
	 *
	 * @return DOMElement The decision.
	 */
	private function decision(DOMElement $root, array $table): DOMElement {
		$key      = DmnTableWriter::identifier(value: (string)($table['key'] ?? 'decision'));
		$decision = DmnTableWriter::element(parent: $root, name: 'decision');
		$decision->setAttribute('id', $key);
		$decision->setAttribute('name', (string)($table['name'] ?? $key));

		$description = (string)($table['description'] ?? '');
		if ($description !== '') {
			DmnTableWriter::element(parent: $decision, name: 'description')->textContent = $description;
		}

		return $decision;

	}//end decision()

	/**
	 * The table's own JSON in the decision's `extensionElements`, for an exact round trip.
	 *
	 * @param DOMElement           $decision The decision.
	 * @param array<string, mixed> $table    The stored table.
	 *
	 * @return void
	 *
	 * @throws JsonException When the table cannot be encoded.
	 */
	private function appendRoundTripCopy(DOMElement $decision, array $table): void {
		$doc       = ($decision->ownerDocument ?? new DOMDocument());
		$extension = DmnTableWriter::element(parent: $decision, name: 'extensionElements');
		$copy      = $doc->createElementNS(self::NS_EXTENSION, self::EXTENSION_PREFIX . ':table');
		$copy->appendChild($doc->createTextNode(json_encode($table, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$extension->appendChild($copy);

	}//end appendRoundTripCopy()

	/**
	 * The `decisionTable` with its inputs, outputs and rules.
	 *
	 * @param DOMElement           $decision The decision.
	 * @param array<string, mixed> $table    The stored table.
	 *
	 * @return void
	 *
	 * @throws JsonException When an output value cannot be written as a literal.
	 */
	private function appendDecisionTable(DOMElement $decision, array $table): void {
		$key           = DmnTableWriter::identifier(value: (string)($table['key'] ?? 'decision'));
		$decisionTable = DmnTableWriter::element(parent: $decision, name: 'decisionTable');
		$decisionTable->setAttribute('id', $key . '-table');
		$decisionTable->setAttribute('hitPolicy', strtoupper((string)($table['hitPolicy'] ?? 'UNIQUE')));

		$this->writeEntries(writer: new DmnTableWriter(table: $decisionTable, key: $key), table: $table);

	}//end appendDecisionTable()

	/**
	 * The table's input and output columns and its rules, in that order.
	 *
	 * @param DmnTableWriter       $writer The writer of the `decisionTable`.
	 * @param array<string, mixed> $table  The stored table.
	 *
	 * @return void
	 *
	 * @throws JsonException When an output value cannot be written as a literal.
	 */
	private function writeEntries(DmnTableWriter $writer, array $table): void {
		foreach (self::listOf(value: $table['inputs'] ?? []) as $position => $input) {
			$writer->input(position: $position, input: (array)$input);
		}

		foreach (self::listOf(value: $table['outputs'] ?? []) as $position => $output) {
			$writer->output(position: $position, output: (array)$output);
		}

		foreach (self::listOf(value: $table['rules'] ?? []) as $position => $rule) {
			$writer->rule(position: $position, rule: (array)$rule);
		}

	}//end writeEntries()

	/**
	 * A stored column or rule list, renumbered from zero.
	 *
	 * @param mixed $value The stored list.
	 *
	 * @return array<int, mixed> The entries.
	 */
	private static function listOf(mixed $value): array {
		return array_values((array)$value);

	}//end listOf()

	/**
	 * A value as a FEEL literal: a string quoted, a number bare, true/false/null as words.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The literal.
	 *
	 * @throws JsonException When a list or object cannot be encoded.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public static function literal(mixed $value): string {
		if (is_string($value) === true) {
			return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		// JSON spells null, true and false exactly as FEEL does. A list or object has no
		// plain FEEL literal here; the round-trip copy keeps it exact.
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	}//end literal()

}//end class
