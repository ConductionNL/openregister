<?php

/**
 * Writes the columns and rules of one DMN 1.3 decision table.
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
 * Appends input columns, output columns and rules to one `decisionTable` element.
 *
 * The table element and the decision id travel with the writer, so each column
 * or rule is written from its position and its stored shape alone.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */
final class DmnTableWriter {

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
	 * Constructor.
	 *
	 * @param DOMElement $table The `decisionTable` element the columns and rules go into.
	 * @param string     $key   The decision id, the prefix of every element id.
	 */
	public function __construct(
		private readonly DOMElement $table,
		private readonly string $key,
	) {
	}//end __construct()

	/**
	 * One input column.
	 *
	 * @param int                  $position The column's position.
	 * @param array<string, mixed> $input    The column: name, optional type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function input(int $position, array $input): void {
		$name    = (string)($input['name'] ?? '');
		$element = self::element(parent: $this->table, name: 'input');
		$element->setAttribute('id', $this->key . '-input-' . $position);
		$element->setAttribute('label', $name);

		$expression = self::element(parent: $element, name: 'inputExpression');
		$expression->setAttribute('id', $this->key . '-input-' . $position . '-expression');
		$expression->setAttribute('typeRef', self::typeRef(type: $input['type'] ?? null));
		self::element(parent: $expression, name: 'text')->textContent = $name;

	}//end input()

	/**
	 * One output column; a declared `values` list becomes `outputValues`, the order PRIORITY reads.
	 *
	 * @param int                  $position The column's position.
	 * @param array<string, mixed> $output   The column: name, optional type and values.
	 *
	 * @return void
	 *
	 * @throws JsonException When a listed value cannot be encoded.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function output(int $position, array $output): void {
		$element = self::element(parent: $this->table, name: 'output');
		$element->setAttribute('id', $this->key . '-output-' . $position);
		$element->setAttribute('name', (string)($output['name'] ?? ''));
		$element->setAttribute('typeRef', self::typeRef(type: $output['type'] ?? null));

		$values = $output['values'] ?? null;
		if (is_array($values) === true && $values !== []) {
			$list = self::element(parent: $element, name: 'outputValues');
			self::element(parent: $list, name: 'text')->textContent = implode(
				',',
				array_map(static fn (mixed $value): string => self::literal(value: $value), array_values($values))
			);
		}

	}//end output()

	/**
	 * One rule: its unary tests as written, its outputs as FEEL literals.
	 *
	 * @param int                  $position The rule's position, its id when it has none.
	 * @param array<string, mixed> $rule     The rule: id, inputEntries, outputEntries.
	 *
	 * @return void
	 *
	 * @throws JsonException When an output entry cannot be encoded.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public function rule(int $position, array $rule): void {
		$id      = $this->key . '-rule-' . self::identifier(value: (string)($rule['id'] ?? $position));
		$element = self::element(parent: $this->table, name: 'rule');
		$element->setAttribute('id', $id);

		if (isset($rule['description']) === true && (string)$rule['description'] !== '') {
			self::element(parent: $element, name: 'description')->textContent = (string)$rule['description'];
		}

		self::inputCells(element: $element, rule: $rule);
		self::outputCells(element: $element, rule: $rule);

	}//end rule()

	/**
	 * Write a rule's input entries as unary tests, each with an id after the rule's.
	 *
	 * @param DOMElement           $element The rule element, with its id set.
	 * @param array<string, mixed> $rule    The rule.
	 *
	 * @return void
	 */
	private static function inputCells(DOMElement $element, array $rule): void {
		$id = $element->getAttribute('id');
		foreach (array_values((array)($rule['inputEntries'] ?? [])) as $index => $entry) {
			$cell = self::element(parent: $element, name: 'inputEntry');
			$cell->setAttribute('id', $id . '-in-' . $index);
			self::element(parent: $cell, name: 'text')->textContent = self::unaryTest(entry: $entry);
		}
	}//end inputCells()

	/**
	 * Write a rule's output entries as literals, each with an id after the rule's.
	 *
	 * @param DOMElement           $element The rule element, with its id set.
	 * @param array<string, mixed> $rule    The rule.
	 *
	 * @return void
	 */
	private static function outputCells(DOMElement $element, array $rule): void {
		$id = $element->getAttribute('id');
		foreach (array_values((array)($rule['outputEntries'] ?? [])) as $index => $entry) {
			$cell = self::element(parent: $element, name: 'outputEntry');
			$cell->setAttribute('id', $id . '-out-' . $index);
			self::element(parent: $cell, name: 'text')->textContent = self::literal(value: $entry);
		}
	}//end outputCells()

	/**
	 * A value made safe for an XML id (an NCName).
	 *
	 * @param string $value The raw value.
	 *
	 * @return string The identifier.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public static function identifier(string $value): string {
		$clean = (string)preg_replace('/[^A-Za-z0-9._-]/', '-', $value);
		if ($clean === '' || preg_match('/^[A-Za-z_]/', $clean) !== 1) {
			$clean = 'd-' . $clean;
		}

		return $clean;

	}//end identifier()

	/**
	 * Creates a DMN element in the parent's document and appends it to the parent.
	 *
	 * @param DOMElement $parent The parent, already part of a document.
	 * @param string     $name   The local name.
	 *
	 * @return DOMElement The new element.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	public static function element(DOMElement $parent, string $name): DOMElement {
		$doc     = ($parent->ownerDocument ?? new DOMDocument());
		$element = $doc->createElementNS(DmnExport::NS_DMN, $name);
		$parent->appendChild($element);

		return $element;

	}//end element()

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
