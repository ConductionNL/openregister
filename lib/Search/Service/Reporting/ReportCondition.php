<?php

/**
 * OpenRegister ReportCondition
 *
 * A condition a report section counts, classifies or lists objects by.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A condition over one object, such as `doneAt IS NULL AND deadline < TODAY`.
 *
 * Accepts the comparisons `<`, `<=`, `>`, `>=`, `=` and `!=` between two operands
 * (a field, `TODAY`, a number or a quoted string), `IS NULL` and `IS NOT NULL`
 * on a field, and `AND` and `OR` with brackets; `AND` binds tighter than `OR`.
 * A comparison with an empty side is false, as in SQL: only `IS NULL` matches an
 * empty field. A comparison against `TODAY` compares calendar days in the time
 * zone of the render date. The condition is parsed once and evaluated per row.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportCondition {

	/**
	 * One token: a number, a quoted string, a name or an operator.
	 *
	 * @var string
	 */
	private const TOKEN_PATTERN = '/\s*(?:(-?\d+(?:\.\d+)?)|\'([^\']*)\'|"([^"]*)"|(@?[A-Za-z_][A-Za-z0-9_.]*)|(<=|>=|!=|<>|[<>=()]))/A';

	/**
	 * The comparison operators.
	 *
	 * @var array<int, string>
	 */
	private const COMPARISONS = ['<', '<=', '>', '>=', '=', '!='];

	/**
	 * The parsed tree.
	 *
	 * @var array<string, mixed>
	 */
	private array $tree;

	/**
	 * The tokens, while parsing.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $tokens = [];

	/**
	 * The next token, while parsing.
	 *
	 * @var integer
	 */
	private int $position = 0;

	/**
	 * The fields the condition reads.
	 *
	 * @var array<string, true>
	 */
	private array $fields = [];

	/**
	 * Parse a condition.
	 *
	 * @param string $condition The condition.
	 *
	 * @throws InvalidArgumentException When the condition is empty or malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(string $condition) {
		$this->tokens   = self::tokenize(condition: $condition);
		$this->position = 0;
		$this->tree     = $this->parseOr();
		if ($this->position !== count($this->tokens)) {
			throw new InvalidArgumentException('The condition has an unexpected `'.$this->tokens[$this->position][1].'`');
		}
	}//end __construct()

	/**
	 * The fields the condition reads, for the read guard.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function fields(): array {
		return array_keys($this->fields);
	}//end fields()

	/**
	 * Whether one object meets the condition.
	 *
	 * @param array<string, mixed> $row   The object, as the row reader gives it.
	 * @param DateTimeImmutable    $today The render date; `TODAY` is its calendar day.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function matches(array $row, DateTimeImmutable $today): bool {
		return $this->evaluate(node: $this->tree, row: $row, today: $today);
	}//end matches()

	/**
	 * Evaluate one node.
	 *
	 * @param array<string, mixed> $node  The node.
	 * @param array<string, mixed> $row   The object.
	 * @param DateTimeImmutable    $today The render date.
	 *
	 * @return boolean
	 */
	private function evaluate(array $node, array $row, DateTimeImmutable $today): bool {
		if ($node['op'] === 'AND') {
			return $this->evaluate(node: $node['left'], row: $row, today: $today) === true
				&& $this->evaluate(node: $node['right'], row: $row, today: $today) === true;
		}

		if ($node['op'] === 'OR') {
			return $this->evaluate(node: $node['left'], row: $row, today: $today) === true
				|| $this->evaluate(node: $node['right'], row: $row, today: $today) === true;
		}

		$left = self::operandValue(operand: $node['left'], row: $row, today: $today);
		if ($node['op'] === 'IS NULL' || $node['op'] === 'IS NOT NULL') {
			return ReportConditionValues::isEmpty(value: $left) === ($node['op'] === 'IS NULL');
		}

		$right = self::operandValue(operand: $node['right'], row: $row, today: $today);

		return ReportConditionValues::compare(left: $left, right: $right, operator: $node['op'], byDay: self::readsToday(node: $node));
	}//end evaluate()

	/**
	 * Whether a comparison has `TODAY` on one side.
	 *
	 * @param array<string, mixed> $node The comparison.
	 *
	 * @return boolean
	 */
	private static function readsToday(array $node): bool {
		return $node['left'] === ['today' => true] || $node['right'] === ['today' => true];
	}//end readsToday()

	/**
	 * The value of an operand for one object.
	 *
	 * @param array<string, mixed> $operand The operand.
	 * @param array<string, mixed> $row     The object.
	 * @param DateTimeImmutable    $today   The render date.
	 *
	 * @return mixed
	 */
	private static function operandValue(array $operand, array $row, DateTimeImmutable $today): mixed {
		if (array_key_exists('field', $operand) === true) {
			return ReportRowFields::valueOf(row: $row, field: $operand['field']);
		}

		if (array_key_exists('today', $operand) === true) {
			return $today;
		}

		return $operand['value'];
	}//end operandValue()

	/**
	 * Split a condition into tokens.
	 *
	 * @param string $condition The condition.
	 *
	 * @return array<int, array{0: string, 1: string}> Pairs of kind and text.
	 *
	 * @throws InvalidArgumentException When the condition is empty or has an unknown character.
	 */
	private static function tokenize(string $condition): array {
		$tokens = [];
		$offset = 0;
		while (trim(substr($condition, $offset)) !== '') {
			if (preg_match(self::TOKEN_PATTERN, $condition, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
				throw new InvalidArgumentException('The condition cannot be read from `'.trim(substr($condition, $offset)).'`');
			}

			$offset  += strlen($match[0]);
			$tokens[] = self::token(match: $match);
		}

		if ($tokens === []) {
			throw new InvalidArgumentException('The condition is empty');
		}

		return $tokens;
	}//end tokenize()

	/**
	 * One token from a match.
	 *
	 * @param array<int, string|null> $match The match.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function token(array $match): array {
		$kinds = [1 => 'number', 2 => 'string', 3 => 'string', 4 => 'name'];
		foreach ($kinds as $group => $kind) {
			if ($match[$group] !== null) {
				return [$kind, $match[$group]];
			}
		}

		$operator = (string) $match[5];
		if ($operator === '<>') {
			$operator = '!=';
		}

		return ['op', $operator];
	}//end token()

	/**
	 * Whether the next token is a keyword, case ignored; takes it when it is.
	 *
	 * @param string $keyword The keyword in upper case.
	 *
	 * @return boolean
	 */
	private function acceptKeyword(string $keyword): bool {
		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] !== 'name' || strtoupper($next[1]) !== $keyword) {
			return false;
		}

		$this->position++;
		return true;
	}//end acceptKeyword()

	/**
	 * Whether the next token is an operator; takes it when it is.
	 *
	 * @param string $operator The operator.
	 *
	 * @return boolean
	 */
	private function acceptOperator(string $operator): bool {
		if (($this->tokens[$this->position] ?? null) !== ['op', $operator]) {
			return false;
		}

		$this->position++;
		return true;
	}//end acceptOperator()

	/**
	 * `a OR b OR ...`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseOr(): array {
		$node = $this->parseAnd();
		while ($this->acceptKeyword(keyword: 'OR') === true) {
			$node = ['op' => 'OR', 'left' => $node, 'right' => $this->parseAnd()];
		}

		return $node;
	}//end parseOr()

	/**
	 * `a AND b AND ...`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseAnd(): array {
		$node = $this->parseTest();
		while ($this->acceptKeyword(keyword: 'AND') === true) {
			$node = ['op' => 'AND', 'left' => $node, 'right' => $this->parseTest()];
		}

		return $node;
	}//end parseAnd()

	/**
	 * A bracketed condition, a comparison or an `IS [NOT] NULL` test.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When no test follows.
	 */
	private function parseTest(): array {
		if ($this->acceptOperator(operator: '(') === true) {
			$node = $this->parseOr();
			if ($this->acceptOperator(operator: ')') === false) {
				throw new InvalidArgumentException('The condition misses a closing bracket');
			}

			return $node;
		}

		$left = $this->parseOperand();
		if ($this->acceptKeyword(keyword: 'IS') === true) {
			return $this->parseNullTest(left: $left);
		}

		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] !== 'op' || in_array($next[1], self::COMPARISONS, true) === false) {
			throw new InvalidArgumentException('The condition needs a comparison or IS NULL after a value');
		}

		$this->position++;

		return ['op' => $next[1], 'left' => $left, 'right' => $this->parseOperand()];
	}//end parseTest()

	/**
	 * The rest of `x IS NULL` or `x IS NOT NULL`.
	 *
	 * @param array<string, mixed> $left The tested operand.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When NULL does not follow.
	 */
	private function parseNullTest(array $left): array {
		$negated = $this->acceptKeyword(keyword: 'NOT');
		if ($this->acceptKeyword(keyword: 'NULL') === false) {
			throw new InvalidArgumentException('IS needs NULL or NOT NULL');
		}

		$operator = 'IS NULL';
		if ($negated === true) {
			$operator = 'IS NOT NULL';
		}

		return ['op' => $operator, 'left' => $left];
	}//end parseNullTest()

	/**
	 * A field, `TODAY`, a number or a quoted string.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When no value is there.
	 */
	private function parseOperand(): array {
		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] === 'op') {
			throw new InvalidArgumentException('The condition ends where a value was expected');
		}

		$this->position++;
		if ($next[0] === 'number') {
			return ['value' => (float) $next[1]];
		}

		if ($next[0] === 'string') {
			return ['value' => $next[1]];
		}

		$upper = strtoupper($next[1]);
		if ($upper === 'TODAY') {
			return ['today' => true];
		}

		if (in_array($upper, ['AND', 'OR', 'IS', 'NOT', 'NULL'], true) === true) {
			throw new InvalidArgumentException('The condition has `'.$next[1].'` where a value was expected');
		}

		$this->fields[$next[1]] = true;
		return ['field' => $next[1]];
	}//end parseOperand()
}//end class
