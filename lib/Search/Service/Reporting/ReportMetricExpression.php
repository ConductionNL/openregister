<?php

/**
 * A calculated metric of a report template: a small arithmetic expression
 * over aggregations of the template's data source.
 *
 * Grammar (case-insensitive function names, nothing else is evaluated):
 *
 *   expr     := term (("+" | "-") term)*
 *   term     := factor (("*" | "/") factor)*
 *   factor   := number | "(" expr ")" | "-" factor | call
 *   call     := COUNT "(" "*" ")" | COUNT "(" field ("=" | "!=") string ")"
 *             | (SUM | AVG | MIN | MAX) "(" field ")"
 *   field    := a property name or `@self.<name>`
 *   string   := '...' or "..."
 *
 * `COUNT(status='afgehandeld') / COUNT(*) * 100` is the share of closed
 * meldingen as a percentage. Every call is one aggregation run by the caller
 * of `evaluate()`, so the caller's rights apply to each. A division by zero
 * makes the whole metric null rather than an error: "no meldingen" has no
 * percentage.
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
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Parses a metric expression once and evaluates it through an aggregation callback.
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricExpression {
	/**
	 * The aggregate functions, by their upper-case name.
	 *
	 * @var array<string, string>
	 */
	private const AGGREGATES = ['COUNT' => 'count', 'SUM' => 'sum', 'AVG' => 'avg', 'MIN' => 'min', 'MAX' => 'max'];

	/**
	 * The parsed expression.
	 *
	 * @var array<string, mixed>
	 */
	private array $tree;

	/**
	 * The tokens while parsing.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $tokens = [];

	/**
	 * The parser's position in the tokens.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * Parse an expression, refusing anything outside the grammar.
	 *
	 * @param string $expression The expression.
	 *
	 * @throws InvalidArgumentException When it does not parse.
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function __construct(string $expression) {
		$this->tokens = self::tokenize(expression: $expression);
		$this->position = 0;
		$this->tree = $this->parseExpression();
		if ($this->position !== count($this->tokens)) {
			throw new InvalidArgumentException(sprintf('Unexpected "%s" in the metric expression', $this->tokens[$this->position][1]));
		}
	}//end __construct()

	/**
	 * The value, with every aggregation answered by `$aggregate`.
	 *
	 * @param callable $aggregate `fn(string $metric, ?string $field, array $extraFilter): int|float|null`, one aggregation over the data source.
	 *
	 * @return float|null The value, or null when it divides by zero or an aggregation has no value.
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function evaluate(callable $aggregate): ?float {
		return self::value(node: $this->tree, aggregate: $aggregate);
	}//end evaluate()

	/**
	 * The expression as tokens: numbers, strings, names, operators.
	 *
	 * @param string $expression The expression.
	 *
	 * @return array<int, array{0: string, 1: string}> `[kind, text]` pairs.
	 *
	 * @throws InvalidArgumentException On a character outside the grammar.
	 */
	private static function tokenize(string $expression): array {
		$pattern = '/\s*(?:(\d+(?:\.\d+)?)|\'([^\']*)\'|"([^"]*)"|(@?[A-Za-z_][A-Za-z0-9_.]*)|(!=|[-+*\/()=,]))/A';
		$tokens = [];
		$offset = 0;
		$length = strlen($expression);
		while ($offset < $length) {
			if (trim(substr($expression, $offset)) === '') {
				break;
			}

			if (preg_match($pattern, $expression, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
				throw new InvalidArgumentException(sprintf('The metric expression cannot be read at "%s"', substr($expression, $offset, 10)));
			}

			$offset += strlen($match[0]);
			$tokens[] = self::token(match: $match);
		}

		if ($tokens === []) {
			throw new InvalidArgumentException('The metric expression is empty');
		}

		return $tokens;
	}//end tokenize()

	/**
	 * One token from a match of the tokenizer pattern (unmatched groups are null).
	 *
	 * @param array<int, string|null> $match The match.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function token(array $match): array {
		if ($match[1] !== null) {
			return ['number', $match[1]];
		}

		if ($match[2] !== null) {
			return ['string', $match[2]];
		}

		if ($match[3] !== null) {
			return ['string', $match[3]];
		}

		if ($match[4] !== null) {
			return ['name', $match[4]];
		}

		return ['op', (string)$match[5]];
	}//end token()

	/**
	 * The next token, or null at the end.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function peek(): ?array {
		return ($this->tokens[$this->position] ?? null);
	}//end peek()

	/**
	 * Take the next token when it is this operator.
	 *
	 * @param string $operator The operator.
	 *
	 * @return bool Whether it was taken.
	 */
	private function accept(string $operator): bool {
		$next = $this->peek();
		if ($next !== null && $next[0] === 'op' && $next[1] === $operator) {
			$this->position++;
			return true;
		}

		return false;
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
			throw new InvalidArgumentException(sprintf('The metric expression expects "%s"', $operator));
		}
	}//end expect()

	/**
	 * Parse `term (("+" | "-") term)*`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseExpression(): array {
		$node = $this->parseTerm();
		while (true) {
			if ($this->accept(operator: '+') === true) {
				$node = ['op' => '+', 'left' => $node, 'right' => $this->parseTerm()];
				continue;
			}

			if ($this->accept(operator: '-') === true) {
				$node = ['op' => '-', 'left' => $node, 'right' => $this->parseTerm()];
				continue;
			}

			return $node;
		}
	}//end parseExpression()

	/**
	 * Parse `factor (("*" | "/") factor)*`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseTerm(): array {
		$node = $this->parseFactor();
		while (true) {
			if ($this->accept(operator: '*') === true) {
				$node = ['op' => '*', 'left' => $node, 'right' => $this->parseFactor()];
				continue;
			}

			if ($this->accept(operator: '/') === true) {
				$node = ['op' => '/', 'left' => $node, 'right' => $this->parseFactor()];
				continue;
			}

			return $node;
		}
	}//end parseTerm()

	/**
	 * Parse a number, a bracketed expression, a negation or a call.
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

		$next = $this->peek();
		if ($next !== null && $next[0] === 'number') {
			$this->position++;
			return ['number' => (float)$next[1]];
		}

		if ($next !== null && $next[0] === 'name') {
			$this->position++;
			return $this->parseCall(name: $next[1]);
		}

		throw new InvalidArgumentException('The metric expression ends where a value was expected');
	}//end parseFactor()

	/**
	 * Parse the arguments of an aggregate call.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException For an unknown function or bad arguments.
	 */
	private function parseCall(string $name): array {
		$metric = (self::AGGREGATES[strtoupper($name)] ?? null);
		if ($metric === null) {
			throw new InvalidArgumentException(
				sprintf('Unknown function "%s" in the metric expression; use one of %s', $name, implode(', ', array_keys(self::AGGREGATES)))
			);
		}

		$this->expect(operator: '(');
		if ($metric === 'count' && $this->accept(operator: '*') === true) {
			$this->expect(operator: ')');
			return ['metric' => 'count', 'field' => null, 'filter' => []];
		}

		$field = $this->peek();
		if ($field === null || $field[0] !== 'name') {
			throw new InvalidArgumentException(sprintf('%s needs a field', strtoupper($name)));
		}

		$this->position++;
		if ($metric !== 'count') {
			$this->expect(operator: ')');
			return ['metric' => $metric, 'field' => $field[1], 'filter' => []];
		}

		return $this->parseCountCondition(field: $field[1]);
	}//end parseCall()

	/**
	 * Parse the `= 'value'` or `!= 'value'` of a COUNT condition and its closing bracket.
	 *
	 * @param string $field The field the condition reads.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the condition is not one.
	 */
	private function parseCountCondition(string $field): array {
		$negated = $this->accept(operator: '!=');
		if ($negated === false) {
			$this->expect(operator: '=');
		}

		$value = $this->peek();
		if ($value === null || in_array($value[0], ['string', 'number'], true) === false) {
			throw new InvalidArgumentException('COUNT needs a quoted value after = or !=');
		}

		$this->position++;
		$this->expect(operator: ')');

		$filterValue = $value[1];
		if ($negated === true) {
			$filterValue = ['ne' => $value[1]];
		}

		return ['metric' => 'count', 'field' => null, 'filter' => [$field => $filterValue]];
	}//end parseCountCondition()

	/**
	 * The value of a node.
	 *
	 * @param array<string, mixed> $node      The node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null
	 */
	private static function value(array $node, callable $aggregate): ?float {
		if (array_key_exists('number', $node) === true) {
			return (float)$node['number'];
		}

		if (array_key_exists('metric', $node) === true) {
			$result = $aggregate($node['metric'], $node['field'], $node['filter']);
			if ($result === null) {
				return null;
			}

			return (float)$result;
		}

		$left = self::value(node: $node['left'], aggregate: $aggregate);
		$right = self::value(node: $node['right'], aggregate: $aggregate);
		if ($left === null || $right === null) {
			return null;
		}

		return match ($node['op']) {
			'+' => $left + $right,
			'-' => $left - $right,
			'*' => $left * $right,
			default => self::divide(left: $left, right: $right),
		};
	}//end value()

	/**
	 * Divide, null for a division by zero.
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

		return $left / $right;
	}//end divide()
}//end class
