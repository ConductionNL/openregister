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
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
final class DmnImportColumns {

	/**
	 * Constructor.
	 *
	 * @param DmnMappingReport      $report Takes the refusals.
	 * @param array<string, string> $types  DMN type names to the evaluator's column types.
	 * @param DmnElements           $dom    DOM reads.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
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
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function input(DOMElement $input): array {
		$name = trim($input->getAttribute('label'));
		$type = '';
		foreach ($this->dom->children(parent: $input) as $child) {
			if ($child->localName !== 'inputExpression') {
				$this->report->refuse(element: $this->dom->named(element: $child), reason: 'Input values and other input constraints are not imported.');
				continue;
			}

			$type = $child->getAttribute('typeRef');
			$name = self::orFallback(text: $this->dom->text(element: $child), fallback: $name);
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
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function output(DOMElement $output): array {
		$where  = $this->dom->named(element: $output);
		$column = [
			'name' => self::orFallback(text: trim($output->getAttribute('name')), fallback: trim($output->getAttribute('label'))),
			'type' => $this->type(typeRef: $output->getAttribute('typeRef'), where: $where),
		];

		$values = $this->outputValues(output: $output, where: $where);
		if ($values !== null) {
			$column['values'] = $values;
		}

		return $column;
	}//end output()

	/**
	 * The declared values of an output column; any other output content is refused.
	 *
	 * @param DOMElement $output The output.
	 * @param string     $where  The output, for the refusals.
	 *
	 * @return array<int, mixed>|null The values of the last `outputValues`, null when there is none.
	 */
	private function outputValues(DOMElement $output, string $where): ?array {
		$values = null;
		foreach ($this->dom->children(parent: $output) as $child) {
			if ($child->localName === 'outputValues') {
				$values = $this->literalList(text: $this->dom->text(element: $child), where: $where . ' outputValues');
				continue;
			}

			$this->report->refuse(
				element: $this->dom->named(element: $child),
				reason: 'Default output entries and other output constraints are not imported.'
			);
		}

		return $values;
	}//end outputValues()

	/**
	 * The text, or the fallback when the text is empty.
	 *
	 * @param string $text     The text.
	 * @param string $fallback The fallback.
	 *
	 * @return string The text or the fallback.
	 */
	private static function orFallback(string $text, string $fallback): string {
		if ($text === '') {
			return $fallback;
		}

		return $text;
	}//end orFallback()

	/**
	 * One rule.
	 *
	 * @param DOMElement                         $rule    The rule.
	 * @param string                             $key     The decision id, stripped from rule ids an export wrote.
	 * @param array<int, array<string, mixed>>   $outputs The output columns read so far, to name a cell's column.
	 *
	 * @return array<string, mixed> The rule: id, inputEntries, outputEntries, and the description when there is one.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function rule(DOMElement $rule, string $key, array $outputs): array {
		$result = ['id' => $this->ruleId(rule: $rule, key: $key), 'inputEntries' => [], 'outputEntries' => []];
		foreach ($this->dom->children(parent: $rule) as $child) {
			$result = $this->ruleContent(child: $child, rule: $result, outputs: $outputs);
		}

		return $result;
	}//end rule()

	/**
	 * One child of a rule read into the rule: an input cell, an output cell or the description; anything else is refused.
	 *
	 * @param DOMElement                       $child   The child.
	 * @param array<string, mixed>             $rule    The rule read so far.
	 * @param array<int, array<string, mixed>> $outputs The output columns, to name a cell's column.
	 *
	 * @return array<string, mixed> The rule with the child read.
	 */
	private function ruleContent(DOMElement $child, array $rule, array $outputs): array {
		match ($child->localName) {
			'inputEntry' => $rule['inputEntries'][] = $this->inputEntry(
				text: $this->dom->text(element: $child),
				where: sprintf('rule %s, input %d', $rule['id'], (count($rule['inputEntries']) + 1))
			),
			'outputEntry' => $rule['outputEntries'][] = $this->literal(
				text: $this->dom->text(element: $child),
				where: sprintf('rule %s, output %s', $rule['id'], self::columnName(outputs: $outputs, index: count($rule['outputEntries'])))
			),
			'description' => $rule['description'] = trim((string)$child->textContent),
			default => $this->refuseRuleContent(id: $rule['id'], child: $child),
		};

		return $rule;
	}//end ruleContent()

	/**
	 * The name of an output column, its position when it has none.
	 *
	 * @param array<int, array<string, mixed>> $outputs The output columns.
	 * @param int                              $index   The column's position.
	 *
	 * @return string The name.
	 */
	private static function columnName(array $outputs, int $index): string {
		return (string)($outputs[$index]['name'] ?? $index);
	}//end columnName()

	/**
	 * Refuse rule content the import does not take.
	 *
	 * @param string     $id    The rule id.
	 * @param DOMElement $child The content.
	 *
	 * @return void
	 */
	private function refuseRuleContent(string $id, DOMElement $child): void {
		$this->report->refuse(
			element: sprintf('rule %s %s', $id, (string)$child->localName),
			reason: 'Annotation columns and other rule content are not imported.'
		);
	}//end refuseRuleContent()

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

		if (self::allValues(members: $members) === false) {
			return $this->refuseTestList(text: $text, where: $where);
		}

		return 'in (' . implode(', ', $members) . ')';
	}//end inputEntry()

	/**
	 * Refuse a list of tests the evaluator does not run, and keep the cell as written.
	 *
	 * @param string $text  The cell.
	 * @param string $where The cell, for the refusal.
	 *
	 * @return string The cell as written.
	 */
	private function refuseTestList(string $text, string $where): string {
		$this->report->refuse(
			element: $where,
			reason: sprintf('"%s" is a list of tests; the evaluator only reads a list whose members are all values.', $text)
		);
		return $text;
	}//end refuseTestList()

	/**
	 * Whether every member is a FEEL literal other than null.
	 *
	 * @param array<int, string> $members The members.
	 *
	 * @return bool True when all are values.
	 */
	private static function allValues(array $members): bool {
		foreach ($members as $member) {
			$literal = self::parseLiteral(text: $member);
			if ($literal['ok'] === false || $literal['value'] === null) {
				return false;
			}
		}

		return true;
	}//end allValues()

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
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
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
		$members = [''];
		$state   = ['quoted' => false, 'escaped' => false, 'depth' => 0];
		foreach (str_split($text) as $char) {
			if ($state['quoted'] === false && $char === ',' && $state['depth'] === 0) {
				$members[] = '';
				continue;
			}

			$members[array_key_last($members)] .= $char;
			$state = self::scanned(state: $state, char: $char);
		}

		return array_map('trim', $members);
	}//end splitTopLevel()

	/**
	 * The scanner state after one character: inside quotes, after a backslash, and the bracket depth.
	 *
	 * @param array{quoted: bool, escaped: bool, depth: int} $state The state before the character.
	 * @param string                                         $char  The character.
	 *
	 * @return array{quoted: bool, escaped: bool, depth: int} The state after it.
	 */
	private static function scanned(array $state, string $char): array {
		if ($state['quoted'] === true) {
			return [
				'quoted'  => ($state['escaped'] === true || $char !== '"'),
				'escaped' => ($state['escaped'] === false && $char === '\\'),
				'depth'   => $state['depth'],
			];
		}

		$depth = $state['depth'] + (int)in_array($char, ['(', '['], true) - (int)in_array($char, [')', ']'], true);
		return ['quoted' => ($char === '"'), 'escaped' => false, 'depth' => $depth];
	}//end scanned()

	/**
	 * Parse one FEEL literal.
	 *
	 * @param string $text The text.
	 *
	 * @return array{ok: bool, value: mixed} Whether it is a literal, and its value.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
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

		return self::parseNumber(text: $text);
	}//end parseLiteral()

	/**
	 * Parse one FEEL number literal.
	 *
	 * @param string $text The trimmed text.
	 *
	 * @return array{ok: bool, value: mixed} Whether it is a number, and its value.
	 */
	private static function parseNumber(string $text): array {
		if (preg_match('/^-?\d+$/', $text) === 1) {
			return ['ok' => true, 'value' => (int)$text];
		}

		if (preg_match('/^-?(\d+\.\d*|\.\d+)$/', $text) === 1) {
			return ['ok' => true, 'value' => (float)$text];
		}

		return ['ok' => false, 'value' => null];
	}//end parseNumber()
}//end class
