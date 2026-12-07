<?php

/**
 * OpenRegister DmnImportColumns
 *
 * Reads the inputs, outputs and rules of one DMN decision table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn\Interchange;

use DOMElement;

/**
 * The columns and rows of one decision table, refusals into the report.
 *
 * Inputs are unary tests and are copied as written (`-` is the empty test);
 * whether the evaluator can run one is the validator's call, made after.
 * Outputs must be FEEL literals the evaluator returns as they are: a string,
 * a number, true, false or null. Anything else (a function call, a path, an
 * arithmetic expression) is refused with the rule and column named.
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnImportColumns {

	/**
	 * Constructor.
	 *
	 * @param DmnMappingReport      $report Takes the refusals.
	 * @param array<string, string> $types  DMN type names to the evaluator's column types.
	 * @param DmnElements           $dom    DOM reads.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function __construct(
		private readonly DmnMappingReport $report,
		private readonly array $types,
		private readonly DmnElements $dom,
	) {
	}//end __construct()

	/**
	 * One input column.
	 *
	 * @param DOMElement $input The input.
	 *
	 * @return array{name: string, type: string} The column.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function input(DOMElement $input): array {
		$name = trim($input->getAttribute('label'));
		$type = '';
		foreach ($this->dom->children(parent: $input) as $child) {
			if ($child->localName === 'inputExpression') {
				$type = $child->getAttribute('typeRef');
				$text = $this->dom->text(element: $child);
				if ($text !== '') {
					$name = $text;
				}

				continue;
			}

			$this->report->refuse(element: $this->dom->named(element: $child), reason: 'Input values and other input constraints are not imported.');
		}

		return ['name' => $name, 'type' => $this->type(typeRef: $type, where: $this->dom->named(element: $input))];
	}//end input()

	/**
	 * One output column.
	 *
	 * @param DOMElement $output The output.
	 *
	 * @return array<string, mixed> The column: name, type and the declared values when there are any.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function output(DOMElement $output): array {
		$where  = $this->dom->named(element: $output);
		$name   = trim($output->getAttribute('name'));
		if ($name === '') {
			$name = trim($output->getAttribute('label'));
		}

		$column = [
			'name' => $name,
			'type' => $this->type(typeRef: $output->getAttribute('typeRef'), where: $where),
		];

		foreach ($this->dom->children(parent: $output) as $child) {
			if ($child->localName === 'outputValues') {
				$column['values'] = $this->literalList(text: $this->dom->text(element: $child), where: $where . ' outputValues');
				continue;
			}

			$this->report->refuse(
				element: $this->dom->named(element: $child),
				reason: 'Default output entries and other output constraints are not imported.'
			);
		}

		return $column;
	}//end output()

	/**
	 * One rule.
	 *
	 * @param DOMElement                         $rule    The rule.
	 * @param string                             $key     The decision id, stripped from rule ids an export wrote.
	 * @param array<int, array<string, mixed>>   $outputs The output columns read so far, to name a cell's column.
	 *
	 * @return array<string, mixed> The rule: id, inputEntries, outputEntries, and the description when there is one.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function rule(DOMElement $rule, string $key, array $outputs): array {
		$id     = $this->ruleId(rule: $rule, key: $key);
		$result = ['id' => $id, 'inputEntries' => [], 'outputEntries' => []];
		foreach ($this->dom->children(parent: $rule) as $child) {
			match ($child->localName) {
				'inputEntry' => $result['inputEntries'][] = $this->inputEntry(
					text: $this->dom->text(element: $child),
					where: sprintf('rule %s, input %d', $id, (count($result['inputEntries']) + 1))
				),
				'outputEntry' => $result['outputEntries'][] = $this->literal(
					text: $this->dom->text(element: $child),
					where: sprintf('rule %s, output %s', $id, (string)($outputs[count($result['outputEntries'])]['name'] ?? count($result['outputEntries'])))
				),
				'description' => $result['description'] = trim((string)$child->textContent),
				default => $this->report->refuse(
					element: sprintf('rule %s %s', $id, (string)$child->localName),
					reason: 'Annotation columns and other rule content are not imported.'
				),
			};
		}

		return $result;
	}//end rule()

	/**
	 * A rule id without the prefix an export wrote.
	 *
	 * @param DOMElement $rule The rule.
	 * @param string     $key  The decision id.
	 *
	 * @return string The id.
	 */
	private function ruleId(DOMElement $rule, string $key): string {
		$id     = trim($rule->getAttribute('id'));
		$prefix = $key . '-rule-';
		if ($key !== '' && str_starts_with($id, $prefix) === true && strlen($id) > strlen($prefix)) {
			return substr($id, strlen($prefix));
		}

		return $id;
	}//end ruleId()

	/**
	 * An input cell: `-` and empty are the empty test, a DMN list of values is the evaluator's set, anything else as written.
	 *
	 * DMN writes "one of these" as a comma-separated list (`"NL","BE"`); the
	 * evaluator writes it `in ("NL", "BE")` and would read the DMN form as one
	 * quoted value, silently matching nothing. A list whose members are not all
	 * values (`< 2, > 5`) is an OR of tests the evaluator does not run: refused.
	 *
	 * @param string $text  The cell.
	 * @param string $where The cell, for the refusal.
	 *
	 * @return string The unary test.
	 */
	private function inputEntry(string $text, string $where): string {
		if ($text === '-') {
			return '';
		}

		$members = self::splitTopLevel(text: $text);
		if (count($members) < 2) {
			return $text;
		}

		foreach ($members as $member) {
			$literal = self::parseLiteral(text: $member);
			if ($literal['ok'] === false || $literal['value'] === null) {
				$this->report->refuse(
					element: $where,
					reason: sprintf('"%s" is a list of tests; the evaluator only reads a list whose members are all values.', $text)
				);
				return $text;
			}
		}

		return 'in (' . implode(', ', $members) . ')';
	}//end inputEntry()

	/**
	 * The evaluator type for a DMN typeRef; an unknown one is refused.
	 *
	 * @param string $typeRef The typeRef, empty for none.
	 * @param string $where   The column, for the refusal.
	 *
	 * @return string The type.
	 */
	private function type(string $typeRef, string $where): string {
		$typeRef = strtolower(trim($typeRef));
		if ($typeRef === '') {
			return 'string';
		}

		if (isset($this->types[$typeRef]) === false) {
			$this->report->refuse(
				element: $where . '@typeRef',
				reason: sprintf('The type %s is not one the evaluator compares (%s).', $typeRef, implode(', ', array_keys($this->types)))
			);
			return 'string';
		}

		return $this->types[$typeRef];
	}//end type()

	/**
	 * A FEEL literal as a value; anything that is not one is refused.
	 *
	 * @param string $text  The FEEL text.
	 * @param string $where The cell, for the refusal.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function literal(string $text, string $where): mixed {
		$value = self::parseLiteral(text: $text);
		if ($value['ok'] === false) {
			$this->report->refuse(
				element: $where,
				reason: sprintf('"%s" is FEEL the evaluator cannot run: an output must be a string, number, true, false or null.', $text)
			);
			return null;
		}

		return $value['value'];
	}//end literal()

	/**
	 * A comma-separated list of FEEL literals, as `outputValues` holds it.
	 *
	 * @param string $text  The list.
	 * @param string $where The element, for the refusal.
	 *
	 * @return array<int, mixed> The values.
	 */
	private function literalList(string $text, string $where): array {
		preg_match_all('/\s*("(?:[^"\\\\]|\\\\.)*"|[^,]+)\s*(?:,|$)/', $text, $matches);

		$values = [];
		foreach ($matches[1] as $item) {
			$values[] = $this->literal(text: trim($item), where: $where);
		}

		return $values;
	}//end literalList()

	/**
	 * Split on the commas outside quotes, brackets and parentheses.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, string> The trimmed members.
	 */
	private static function splitTopLevel(string $text): array {
		$members  = [''];
		$inQuotes = false;
		$depth    = 0;
		$escaped  = false;
		foreach (str_split($text) as $char) {
			if ($inQuotes === false && $char === ',' && $depth === 0) {
				$members[] = '';
				continue;
			}

			$members[array_key_last($members)] .= $char;
			if ($inQuotes === true) {
				$inQuotes = ($escaped === true || $char !== '"');
				$escaped  = ($escaped === false && $char === '\\');
				continue;
			}

			$inQuotes = ($char === '"');
			$depth   += (int)in_array($char, ['(', '['], true) - (int)in_array($char, [')', ']'], true);
		}

		return array_map('trim', $members);
	}//end splitTopLevel()

	/**
	 * Parse one FEEL literal.
	 *
	 * @param string $text The text.
	 *
	 * @return array{ok: bool, value: mixed} Whether it is a literal, and its value.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public static function parseLiteral(string $text): array {
		$text = trim($text);
		$fixed = ['' => null, 'null' => null, 'true' => true, 'false' => false];
		if (array_key_exists($text, $fixed) === true) {
			return ['ok' => true, 'value' => $fixed[$text]];
		}

		if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"$/s', $text, $string) === 1) {
			return ['ok' => true, 'value' => (string)preg_replace('/\\\\(.)/s', '$1', $string[1])];
		}

		if (preg_match('/^-?\d+$/', $text) === 1) {
			return ['ok' => true, 'value' => (int)$text];
		}

		if (preg_match('/^-?(\d+\.\d*|\.\d+)$/', $text) === 1) {
			return ['ok' => true, 'value' => (float)$text];
		}

		return ['ok' => false, 'value' => null];
	}//end parseLiteral()
}//end class
