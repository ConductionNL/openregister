<?php

/**
 * ReportObjectExpression — an arithmetic expression over one object's fields.
 *
 * Grammar (case-insensitive function names, nothing else is evaluated):
 *
 *   expr   := term (("+" | "-") term)*
 *   term   := factor (("*" | "/") factor)*
 *   factor := number | "(" expr ")" | "-" factor
 *           | MONTHS_IN_PERIOD "(" field "," field ")" | field
 *
 * `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`
 * is one employee's yearly commuting kilometres. `SUMEXPR(...)` in a calculated
 * metric sums it over a section's objects. A field that is empty or not a number,
 * and a division by zero, make the object's value null: it adds nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Parses a per-object expression once and evaluates it for each object.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportObjectExpression {
	/**
	 * The function that counts the months of the period a date range covers.
	 *
	 * @var string
	 */
	public const MONTHS_IN_PERIOD = 'MONTHS_IN_PERIOD';

	/**
	 * The parsed expression.
	 *
	 * @var array<string, mixed>
	 */
	private array $tree;

	/**
	 * The fields the expression reads, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $fields = [];

	/**
	 * The parser's position in the tokens.
	 *
	 * @var integer
	 */
	private int $position = 0;

	/**
	 * Parse an expression from its tokens, as ReportMetricTokens gives them.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 *
	 * @throws InvalidArgumentException When they do not form an expression.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function __construct(private readonly array $tokens) {
		if ($tokens === []) {
			throw new InvalidArgumentException('SUMEXPR needs an expression');
		}

		$this->tree = $this->parseExpression();
		if ($this->position !== count($this->tokens)) {
			throw new InvalidArgumentException(sprintf('Unexpected "%s" in the per-object expression', $this->tokens[$this->position][1]));
		}
	}//end __construct()

	/**
	 * Parse an expression from its text.
	 *
	 * @param string $expression The expression.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When it does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricTokens is a stateless tokenizer over its argument.
	 */
	public static function of(string $expression): self {
		return new self(tokens: ReportMetricTokens::of(expression: $expression));
	}//end of()

	/**
	 * The fields the expression reads, for the row reader and its read guard.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function fields(): array {
		return array_keys($this->fields);
	}//end fields()

	/**
	 * The value for one object, or null when a field is missing or it divides by zero.
	 *
	 * @param array<string, mixed> $row    The object, as the row reader gives it.
	 * @param ReportPeriod|null    $period The report period; without it MONTHS_IN_PERIOD has no value.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function valueFor(array $row, ?ReportPeriod $period): ?float {
		return self::valueOf(node: $this->tree, row: $row, period: $period);
	}//end valueFor()

	/**
	 * The value of one node.
	 *
	 * @param array<string, mixed> $node   The node.
	 * @param array<string, mixed> $row    The object.
	 * @param ReportPeriod|null    $period The report period.
	 *
	 * @return float|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields and ReportPeriodMonths are stateless readers.
	 */
	private static function valueOf(array $node, array $row, ?ReportPeriod $period): ?float {
		if (array_key_exists('number', $node) === true) {
			return $node['number'];
		}

		if (array_key_exists('field', $node) === true) {
			$value = ReportRowFields::valueOf(row: $row, field: $node['field']);
			if (is_numeric($value) === false) {
				return null;
			}

			return (float) $value;
		}

		if (array_key_exists('months', $node) === true) {
			return self::months(node: $node, row: $row, period: $period);
		}

		$left  = self::valueOf(node: $node['left'], row: $row, period: $period);
		$right = self::valueOf(node: $node['right'], row: $row, period: $period);
		if ($left === null || $right === null) {
			return null;
		}

		return self::apply(operator: $node['op'], left: $left, right: $right);
	}//end valueOf()

	/**
	 * The months of the period an object's date range covers.
	 *
	 * @param array<string, mixed> $node   The MONTHS_IN_PERIOD node.
	 * @param array<string, mixed> $row    The object.
	 * @param ReportPeriod|null    $period The report period.
	 *
	 * @return float|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields and ReportPeriodMonths are stateless readers.
	 */
	private static function months(array $node, array $row, ?ReportPeriod $period): ?float {
		if ($period === null) {
			return null;
		}

		$months = ReportPeriodMonths::count(
			start: ReportRowFields::valueOf(row: $row, field: $node['months'][0]),
			end: ReportRowFields::valueOf(row: $row, field: $node['months'][1]),
			period: $period
		);
		if ($months === null) {
			return null;
		}

		return (float) $months;
	}//end months()

	/**
	 * One arithmetic step; null for a division by zero.
	 *
	 * @param string $operator One of + - * /.
	 * @param float  $left     The left side.
	 * @param float  $right    The right side.
	 *
	 * @return float|null
	 */
	private static function apply(string $operator, float $left, float $right): ?float {
		return match ($operator) {
			'+' => ($left + $right),
			'-' => ($left - $right),
			'*' => ($left * $right),
			default => self::divide(left: $left, right: $right),
		};
	}//end apply()

	/**
	 * A division; null when the divisor is zero.
	 *
	 * @param float $left  The dividend.
	 * @param float $right The divisor.
	 *
	 * @return float|null
	 */
	private static function divide(float $left, float $right): ?float {
		if ($right === 0.0) {
			return null;
		}

		return ($left / $right);
	}//end divide()

	/**
	 * Take the next token when it is this operator.
	 *
	 * @param string $operator The operator.
	 *
	 * @return boolean Whether it was taken.
	 */
	private function accept(string $operator): bool {
		if (($this->tokens[$this->position] ?? null) !== ['op', $operator]) {
			return false;
		}

		$this->position++;
		return true;
	}//end accept()

	/**
	 * Take the next token, which must be this operator.
	 *
	 * @param string $operator The operator.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is something else.
	 */
	private function expect(string $operator): void {
		if ($this->accept(operator: $operator) === false) {
			throw new InvalidArgumentException(sprintf('The per-object expression expects "%s"', $operator));
		}
	}//end expect()

	/**
	 * Take the next token, which must be a name.
	 *
	 * @param string $message The refusal when it is something else.
	 *
	 * @return string The name.
	 *
	 * @throws InvalidArgumentException When it is something else.
	 */
	private function takeName(string $message): string {
		$next = ($this->tokens[$this->position] ?? null);
		if ($next === null || $next[0] !== 'name') {
			throw new InvalidArgumentException($message);
		}

		$this->position++;
		return $next[1];
	}//end takeName()

	/**
	 * Parse `term (("+" | "-") term)*`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseExpression(): array {
		$node = $this->parseTerm();
		while (($operator = $this->acceptAny(operators: ['+', '-'])) !== null) {
			$node = ['op' => $operator, 'left' => $node, 'right' => $this->parseTerm()];
		}

		return $node;
	}//end parseExpression()

	/**
	 * Parse `factor (("*" | "/") factor)*`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseTerm(): array {
		$node = $this->parseFactor();
		while (($operator = $this->acceptAny(operators: ['*', '/'])) !== null) {
			$node = ['op' => $operator, 'left' => $node, 'right' => $this->parseFactor()];
		}

		return $node;
	}//end parseTerm()

	/**
	 * Take the next token when it is one of these operators.
	 *
	 * @param array<int, string> $operators The operators.
	 *
	 * @return string|null The operator taken, or null.
	 */
	private function acceptAny(array $operators): ?string {
		foreach ($operators as $operator) {
			if ($this->accept(operator: $operator) === true) {
				return $operator;
			}
		}

		return null;
	}//end acceptAny()

	/**
	 * Parse a number, a bracketed expression, a negation, MONTHS_IN_PERIOD or a field.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When none of those follows.
	 */
	private function parseFactor(): array {
		if ($this->accept(operator: '(') === true) {
			$node = $this->parseExpression();
			$this->expect(operator: ')');
			return $node;
		}

		if ($this->accept(operator: '-') === true) {
			return ['op' => '-', 'left' => ['number' => 0.0], 'right' => $this->parseFactor()];
		}

		$next = ($this->tokens[$this->position] ?? null);
		if ($next !== null && $next[0] === 'number') {
			$this->position++;
			return ['number' => (float) $next[1]];
		}

		$name = $this->takeName(message: 'The per-object expression ends where a value was expected');
		if (strtoupper($name) === self::MONTHS_IN_PERIOD) {
			return $this->parseMonths();
		}

		$this->fields[$name] = true;
		return ['field' => $name];
	}//end parseFactor()

	/**
	 * The arguments of MONTHS_IN_PERIOD: the start and end date fields.
	 *
	 * @return array{months: array{0: string, 1: string}}
	 *
	 * @throws InvalidArgumentException When a field is missing.
	 */
	private function parseMonths(): array {
		$this->expect(operator: '(');
		$start = $this->takeName(message: 'MONTHS_IN_PERIOD needs a start and an end date field');
		$this->expect(operator: ',');
		$end = $this->takeName(message: 'MONTHS_IN_PERIOD needs a start and an end date field');
		$this->expect(operator: ')');

		$this->fields[$start] = true;
		$this->fields[$end]   = true;
		return ['months' => [$start, $end]];
	}//end parseMonths()
}//end class
