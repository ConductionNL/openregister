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
 * (a field, `TODAY`, `NOW` with an optional hour offset such as `NOW - 6h`, `PERIOD_START`, `PERIOD_END`, a number
 * or a quoted string), `IS NULL` and `IS NOT NULL`
 * on a field, and `AND` and `OR` with brackets; `AND` binds tighter than `OR`.
 * A comparison with an empty side is false, as in SQL: only `IS NULL` matches an
 * empty field. A comparison against `TODAY` compares calendar days in the time
 * zone of the render date. `PERIOD_START` and `PERIOD_END` are the first and last
 * day of the report period, compared as calendar days too; without a period a
 * comparison with them is false. `ME` is the Nextcloud user id of whoever renders the report, so a section can
 * count the reader's own objects (`user = ME`); without a signed-in reader (a scheduled export) it matches nothing.
 * The condition is parsed once and evaluated per row.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportCondition {

	/**
	 * The comparison operators.
	 *
	 * @var array<int, string>
	 */
	private const COMPARISONS = ['<', '<=', '>', '>=', '=', '!='];

	/**
	 * The names that stand for a value of the render rather than a field.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const NAMED_OPERANDS = [
		'TODAY'        => ['today' => true],
		'ME'           => ['reader' => true],
		'PERIOD_START' => ['period' => 'from'],
		'PERIOD_END'   => ['period' => 'to'],
	];

	/**
	 * The report period `PERIOD_START` and `PERIOD_END` name; without one a comparison with them is false.
	 *
	 * @var ReportPeriod|null
	 */
	private ?ReportPeriod $period = null;

	/**
	 * The Nextcloud user id `ME` stands for; null when nobody is signed in, so a comparison with it is false.
	 *
	 * @var string|null
	 */
	private ?string $reader = null;

	/**
	 * The `NOT EXISTS` tests, by the number the parsed tree names them with.
	 *
	 * @var array<int, ReportAbsentRelation>
	 */
	private array $absent = [];

	/**
	 * The ids each `NOT EXISTS` test found a related object for; set by withLinked() before matching.
	 *
	 * @var array<int, array<string, true>>
	 */
	private array $linked = [];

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
	 * Compares the values of one object.
	 *
	 * @var ReportConditionValues
	 */
	private ReportConditionValues $values;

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
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportAbsentRelation::extract() and ReportConditionTokens::read() are pure parses of the text.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(string $condition) {
		$this->values   = new ReportConditionValues();
		$extracted      = ReportAbsentRelation::extract(condition: $condition);
		$this->absent   = $extracted['relations'];
		$this->tokens   = ReportConditionTokens::read(condition: $extracted['text']);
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
		$fields = array_keys($this->fields);
		if ($this->absent !== []) {
			$fields[] = '@self.uuid';
		}

		return $fields;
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
		return $this->evaluate(
			node: $this->tree,
			subject: new ReportConditionSubject(row: $row, today: $today, period: $this->period, reader: $this->reader)
		);
	}//end matches()

	/**
	 * The `NOT EXISTS` tests of the condition, in the order they are written.
	 *
	 * @return array<int, ReportAbsentRelation>
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function absentRelations(): array {
		return $this->absent;
	}//end absentRelations()

	/**
	 * The same condition with the ids each `NOT EXISTS` test found a related object for.
	 *
	 * @param array<int, array<string, true>> $linked The ids by test, as ReportAbsentRelation::linkedIds() gives them.
	 *
	 * @return self A copy; this condition is left as it is.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function withLinked(array $linked): self {
		$copy         = clone $this;
		$copy->linked = $linked;

		return $copy;
	}//end withLinked()

	/**
	 * The same condition for a report period: `PERIOD_START` and `PERIOD_END` become its first and last day.
	 *
	 * @param ReportPeriod $period The report period.
	 *
	 * @return self A copy; this condition is left as it is.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function forPeriod(ReportPeriod $period): self {
		$copy = clone $this;
		$copy->period = $period;

		return $copy;
	}//end forPeriod()

	/**
	 * The same condition for a reader: `ME` becomes the user id.
	 *
	 * @param string|null $reader The Nextcloud user id of whoever renders the report; null when nobody is signed in.
	 *
	 * @return self A copy; this condition is left as it is.
	 *
	 * @spec openspec/changes/report-reader-conditions/specs/rapportage-bi-export/spec.md
	 */
	public function forReader(?string $reader): self {
		$copy         = clone $this;
		$copy->reader = $reader;

		return $copy;
	}//end forReader()

	/**
	 * Evaluate one node.
	 *
	 * @param array<string, mixed>   $node    The node.
	 * @param ReportConditionSubject $subject The object and the render date.
	 *
	 * @return boolean
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportAbsentRelation::holds() reads the object against a precomputed set.
	 */
	private function evaluate(array $node, ReportConditionSubject $subject): bool {
		return match ($node['op']) {
			'ABSENT' => ReportAbsentRelation::holds(linked: ($this->linked[$node['index']] ?? null), row: $subject->row),
			'AND' => $this->evaluate(node: $node['left'], subject: $subject) === true
				&& $this->evaluate(node: $node['right'], subject: $subject) === true,
			'OR' => $this->evaluate(node: $node['left'], subject: $subject) === true
				|| $this->evaluate(node: $node['right'], subject: $subject) === true,
			default => $this->test(node: $node, subject: $subject),
		};
	}//end evaluate()

	/**
	 * Evaluate one comparison or null test.
	 *
	 * @param array<string, mixed>   $node    The comparison.
	 * @param ReportConditionSubject $subject The object and the render date.
	 *
	 * @return boolean
	 */
	private function test(array $node, ReportConditionSubject $subject): bool {
		$left = $subject->valueOf(operand: $node['left']);
		if ($node['op'] === 'IS NULL' || $node['op'] === 'IS NOT NULL') {
			return $this->values->isEmptyValue(value: $left) === ($node['op'] === 'IS NULL');
		}

		$pair = new ReportValuePair(
			values: [$left, $subject->valueOf(operand: $node['right'])],
			byDay: $this->values->comparesDays(node: $node)
		);
		return $this->values->compareValues(pair: $pair, operator: $node['op']);
	}//end test()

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
	 * A `NOT EXISTS` test, when the next token names one; takes it when it does.
	 *
	 * @return array<string, mixed>|null
	 */
	private function acceptAbsent(): ?array {
		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] !== 'name' || preg_match('/^__absent(\d+)$/', $next[1], $match) !== 1) {
			return null;
		}

		$this->position++;

		return ['op' => 'ABSENT', 'index' => (int) $match[1]];
	}//end acceptAbsent()

	/**
	 * A bracketed condition, a comparison or an `IS [NOT] NULL` test.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When no test follows.
	 */
	private function parseTest(): array {
		if ($this->acceptOperator(operator: '(') === true) {
			return $this->parseBracketed();
		}

		$absent = $this->acceptAbsent();
		if ($absent !== null) {
			return $absent;
		}

		$left = $this->parseOperand();
		if ($this->acceptKeyword(keyword: 'IS') === true) {
			return $this->parseNullTest(left: $left);
		}

		return $this->parseComparison(left: $left);
	}//end parseTest()

	/**
	 * The condition inside an opened bracket, and its closing bracket.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the closing bracket is missing.
	 */
	private function parseBracketed(): array {
		$node = $this->parseOr();
		if ($this->acceptOperator(operator: ')') === false) {
			throw new InvalidArgumentException('The condition misses a closing bracket');
		}

		return $node;
	}//end parseBracketed()

	/**
	 * The comparison operator and right operand after a left operand.
	 *
	 * @param array<string, mixed> $left The left operand.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When no comparison follows.
	 */
	private function parseComparison(array $left): array {
		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] !== 'op' || in_array($next[1], self::COMPARISONS, true) === false) {
			throw new InvalidArgumentException('The condition needs a comparison or IS NULL after a value');
		}

		$this->position++;

		return ['op' => $next[1], 'left' => $left, 'right' => $this->parseOperand()];
	}//end parseComparison()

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
	 * A field, `TODAY`, `ME`, `PERIOD_START`, `PERIOD_END`, a number or a quoted string.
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

		if ($next[0] === 'offset') {
			throw new InvalidArgumentException('The condition has an hour offset `'.$next[1].'` that does not follow NOW');
		}

		$this->position++;

		return match ($next[0]) {
			'number' => ['value' => (float) $next[1]],
			'string' => ['value' => $next[1]],
			default => $this->nameOperand(name: $next[1]),
		};
	}//end parseOperand()

	/**
	 * A bare name as an operand: `NOW` with its hour offset, `TODAY`, `PERIOD_START`, `PERIOD_END`, or a field the condition reads.
	 *
	 * @param string $name The name as written.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the name is a keyword.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportHourOffset is a stateless reader of the tokens.
	 */
	private function nameOperand(string $name): array {
		$upper = strtoupper($name);
		if ($upper === 'NOW') {
			[$hours, $this->position] = ReportHourOffset::read(tokens: $this->tokens, position: $this->position);
			return ['now' => $hours];
		}

		if (array_key_exists($upper, self::NAMED_OPERANDS) === true) {
			return self::NAMED_OPERANDS[$upper];
		}

		if (in_array($upper, ['AND', 'OR', 'IS', 'NOT', 'NULL'], true) === true) {
			throw new InvalidArgumentException('The condition has `'.$name.'` where a value was expected');
		}

		$this->fields[$name] = true;
		return ['field' => $name];
	}//end nameOperand()
}//end class
