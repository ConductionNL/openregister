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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use JsonException;

/**
 * Writes one stored decision table as a DMN 1.3 document.
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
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
	 * The DMN typeRef for each type the evaluator declares.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_REFS = [
		'string'  => 'string',
		'number'  => 'number',
		'integer' => 'number',
		'boolean' => 'boolean',
		'date'    => 'date',
	];

	/**
	 * The DMN document for one stored table.
	 *
	 * @param array<string, mixed> $table The stored table: key, name, hitPolicy, inputs, outputs, rules.
	 *
	 * @return string The DMN 1.3 XML.
	 *
	 * @throws JsonException When the table cannot be encoded for the round-trip copy.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function export(array $table): string {
		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		$key  = self::identifier(value: (string)($table['key'] ?? 'decision'));
		$name = (string)($table['name'] ?? $key);

		$root = $doc->createElementNS(self::NS_DMN, 'definitions');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:' . self::EXTENSION_PREFIX, self::NS_EXTENSION);
		$root->setAttribute('id', 'definitions-' . $key);
		$root->setAttribute('name', $name);
		$root->setAttribute('namespace', self::NS_EXTENSION . '/' . $key);
		$doc->appendChild($root);

		$decision = self::element(doc: $doc, name: 'decision', parent: $root);
		$decision->setAttribute('id', $key);
		$decision->setAttribute('name', $name);

		$description = (string)($table['description'] ?? '');
		if ($description !== '') {
			self::element(doc: $doc, name: 'description', parent: $decision)->textContent = $description;
		}

		$extension = self::element(doc: $doc, name: 'extensionElements', parent: $decision);
		$copy      = $doc->createElementNS(self::NS_EXTENSION, self::EXTENSION_PREFIX . ':table');
		$copy->appendChild($doc->createTextNode(json_encode($table, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$extension->appendChild($copy);

		$decisionTable = self::element(doc: $doc, name: 'decisionTable', parent: $decision);
		$decisionTable->setAttribute('id', $key . '-table');
		$decisionTable->setAttribute('hitPolicy', strtoupper((string)($table['hitPolicy'] ?? 'UNIQUE')));

		$inputs = array_values((array)($table['inputs'] ?? []));
		foreach ($inputs as $position => $input) {
			self::writeInput(doc: $doc, parent: $decisionTable, key: $key, position: $position, input: (array)$input);
		}

		$outputs = array_values((array)($table['outputs'] ?? []));
		foreach ($outputs as $position => $output) {
			self::writeOutput(doc: $doc, parent: $decisionTable, key: $key, position: $position, output: (array)$output);
		}

		foreach (array_values((array)($table['rules'] ?? [])) as $position => $rule) {
			self::writeRule(doc: $doc, parent: $decisionTable, key: $key, position: $position, rule: (array)$rule);
		}

		return (string)$doc->saveXML();

	}//end export()

	/**
	 * One input column.
	 *
	 * @param DOMDocument          $doc      The document.
	 * @param DOMElement           $parent   The decision table.
	 * @param string               $key      The decision id.
	 * @param int                  $position The column's position.
	 * @param array<string, mixed> $input    The column: name, optional type.
	 *
	 * @return void
	 */
	private static function writeInput(DOMDocument $doc, DOMElement $parent, string $key, int $position, array $input): void {
		$name    = (string)($input['name'] ?? '');
		$element = self::element(doc: $doc, name: 'input', parent: $parent);
		$element->setAttribute('id', $key . '-input-' . $position);
		$element->setAttribute('label', $name);

		$expression = self::element(doc: $doc, name: 'inputExpression', parent: $element);
		$expression->setAttribute('id', $key . '-input-' . $position . '-expression');
		$expression->setAttribute('typeRef', self::typeRef(type: $input['type'] ?? null));
		self::element(doc: $doc, name: 'text', parent: $expression)->textContent = $name;

	}//end writeInput()

	/**
	 * One output column; a declared `values` list becomes `outputValues`, the order PRIORITY reads.
	 *
	 * @param DOMDocument          $doc      The document.
	 * @param DOMElement           $parent   The decision table.
	 * @param string               $key      The decision id.
	 * @param int                  $position The column's position.
	 * @param array<string, mixed> $output   The column: name, optional type and values.
	 *
	 * @return void
	 */
	private static function writeOutput(DOMDocument $doc, DOMElement $parent, string $key, int $position, array $output): void {
		$element = self::element(doc: $doc, name: 'output', parent: $parent);
		$element->setAttribute('id', $key . '-output-' . $position);
		$element->setAttribute('name', (string)($output['name'] ?? ''));
		$element->setAttribute('typeRef', self::typeRef(type: $output['type'] ?? null));

		$values = $output['values'] ?? null;
		if (is_array($values) === true && $values !== []) {
			$list = self::element(doc: $doc, name: 'outputValues', parent: $element);
			self::element(doc: $doc, name: 'text', parent: $list)->textContent = implode(
				',',
				array_map(static fn (mixed $value): string => self::literal(value: $value), array_values($values))
			);
		}

	}//end writeOutput()

	/**
	 * One rule: its unary tests as written, its outputs as FEEL literals.
	 *
	 * @param DOMDocument          $doc      The document.
	 * @param DOMElement           $parent   The decision table.
	 * @param string               $key      The decision id.
	 * @param int                  $position The rule's position, its id when it has none.
	 * @param array<string, mixed> $rule     The rule: id, inputEntries, outputEntries.
	 *
	 * @return void
	 */
	private static function writeRule(DOMDocument $doc, DOMElement $parent, string $key, int $position, array $rule): void {
		$id      = (string)($rule['id'] ?? $position);
		$element = self::element(doc: $doc, name: 'rule', parent: $parent);
		$element->setAttribute('id', $key . '-rule-' . self::identifier(value: $id));

		if (isset($rule['description']) === true && (string)$rule['description'] !== '') {
			self::element(doc: $doc, name: 'description', parent: $element)->textContent = (string)$rule['description'];
		}

		foreach (array_values((array)($rule['inputEntries'] ?? [])) as $index => $entry) {
			$cell = self::element(doc: $doc, name: 'inputEntry', parent: $element);
			$cell->setAttribute('id', $key . '-rule-' . self::identifier(value: $id) . '-in-' . $index);
			self::element(doc: $doc, name: 'text', parent: $cell)->textContent = self::unaryTest(entry: $entry);
		}

		foreach (array_values((array)($rule['outputEntries'] ?? [])) as $index => $entry) {
			$cell = self::element(doc: $doc, name: 'outputEntry', parent: $element);
			$cell->setAttribute('id', $key . '-rule-' . self::identifier(value: $id) . '-out-' . $index);
			self::element(doc: $doc, name: 'text', parent: $cell)->textContent = self::literal(value: $entry);
		}

	}//end writeRule()

	/**
	 * A unary test as DMN writes it: empty and null both mean "any", which DMN spells `-`.
	 *
	 * @param mixed $entry The stored input entry.
	 *
	 * @return string The cell text.
	 */
	private static function unaryTest(mixed $entry): string {
		if ($entry === null || trim((string)$entry) === '') {
			return '-';
		}

		// The evaluator's set `in ("NL", "BE")` is a DMN list of values: `"NL", "BE"`.
		if (preg_match('/^in\s*\((.*\S.*)\)$/s', trim((string)$entry), $set) === 1) {
			return rtrim(trim($set[1]), ',');
		}

		return (string)$entry;

	}//end unaryTest()

	/**
	 * A value as a FEEL literal: a string quoted, a number bare, true/false/null as words.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The literal.
	 *
	 * @throws JsonException When a list or object cannot be encoded.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public static function literal(mixed $value): string {
		if ($value === null) {
			return 'null';
		}

		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		if (is_string($value) === true) {
			return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
		}

		// A list or object has no plain FEEL literal here; the round-trip copy keeps it exact.
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	}//end literal()

	/**
	 * The DMN typeRef for a declared type; an undeclared or unknown type is a string, as the evaluator reads it.
	 *
	 * @param mixed $type The declared type.
	 *
	 * @return string The typeRef.
	 */
	private static function typeRef(mixed $type): string {
		return self::TYPE_REFS[strtolower((string)($type ?? 'string'))] ?? 'string';

	}//end typeRef()

	/**
	 * A value made safe for an XML id (an NCName).
	 *
	 * @param string $value The raw value.
	 *
	 * @return string The identifier.
	 */
	private static function identifier(string $value): string {
		$clean = (string)preg_replace('/[^A-Za-z0-9._-]/', '-', $value);
		if ($clean === '' || preg_match('/^[A-Za-z_]/', $clean) !== 1) {
			$clean = 'd-' . $clean;
		}

		return $clean;

	}//end identifier()

	/**
	 * Creates a DMN element and appends it.
	 *
	 * @param DOMDocument $doc    The document.
	 * @param string      $name   The local name.
	 * @param DOMElement  $parent The parent.
	 *
	 * @return DOMElement The new element.
	 */
	private static function element(DOMDocument $doc, string $name, DOMElement $parent): DOMElement {
		$element = $doc->createElementNS(self::NS_DMN, $name);
		$parent->appendChild($element);

		return $element;

	}//end element()
}//end class
