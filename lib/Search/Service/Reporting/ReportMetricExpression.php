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
 *             | DATEDIFF "(" field "," field ["," unit] ")"
 *             | DATEDIFF_WORKDAYS "(" field "," field ["," calendar] ")"
 *             | (WITHIN | GROUPS) "(" section key ")"
 *   field    := a property name or `@self.<name>`
 *   string   := '...' or "..."
 *
 * `COUNT(status='afgehandeld') / COUNT(*) * 100` is the share of closed
 * meldingen as a percentage. Every call is one aggregation run by the caller
 * of `evaluate()`, so the caller's rights apply to each. A division by zero
 * makes the whole metric null rather than an error: "no meldingen" has no
 * percentage.
 *
 * `DATEDIFF(@self.updated, @self.created, 'days')` is the average, over the
 * source's objects, of the first date minus the second, in `days` (the
 * default), `weeks`, `hours`, `minutes` or `seconds`: the average handling
 * time. An object missing either date does not count.
 *
 * `DATEDIFF_WORKDAYS(closedAt, startedAt)` counts the working days after the
 * second date up to and including the first, on the instance's working
 * calendar (weekends and the holidays an administrator configured), or on
 * the calendar whose slug is the quoted third argument. Friday to the next
 * Tuesday with Monday a holiday is 1.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Parses a metric expression once and evaluates it through an aggregation callback.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricExpression {
	/**
	 * The aggregate functions, by their upper-case name.
	 *
	 * @var array<string, string>
	 */
	private const AGGREGATES = ['COUNT' => 'count', 'SUM' => 'sum', 'AVG' => 'avg', 'MIN' => 'min', 'MAX' => 'max'];

	/**
	 * The metric name of a DATEDIFF call, as `evaluate()` hands it to the aggregator.
	 */
	public const DATEDIFF = 'datediff';

	/**
	 * The metric name of a WITHIN call: the size of a named section's key set.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public const WITHIN = 'within';

	/**
	 * The metric name of a GROUPS call: the number of groups a named section kept.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public const GROUPS = 'groups';

	/**
	 * The units of DATEDIFF, in seconds.
	 *
	 * @var array<string, int>
	 */
	public const DATEDIFF_UNITS = ['seconds' => 1, 'minutes' => 60, 'hours' => 3600, 'days' => 86400, 'weeks' => 604800];

	/**
	 * The DATEDIFF unit of DATEDIFF_WORKDAYS: whole working days on a working calendar.
	 */
	public const WORKDAYS = 'workdays';

	/**
	 * The functions with their own argument shape, by upper-case name, and the method that parses each.
	 *
	 * @var array<string, string>
	 */
	private const SPECIAL_CALLS = [
		'DATEDIFF' => 'parseDateDiff',
		'DATEDIFF_WORKDAYS' => 'parseWorkdays',
		'WITHIN' => 'parseWithin',
		'GROUPS' => 'parseGroups',
	];

	/**
	 * One token: a number, a quoted string, a name or an operator, each in its own group.
	 *
	 * @var string
	 */
	private const TOKEN_PATTERN = '/\s*(?:(\d+(?:\.\d+)?)|\'([^\']*)\'|"([^"]*)"|(@?[A-Za-z_][A-Za-z0-9_.]*)|(!=|[-+*\/()=,]))/A';

	/**
	 * The token kind of each group of TOKEN_PATTERN but the last (an operator).
	 *
	 * @var array<int, string>
	 */
	private const TOKEN_KINDS = [1 => 'number', 2 => 'string', 3 => 'string', 4 => 'name'];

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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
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
	 * @param callable $aggregate `fn(string $metric, ?string $field, array $extraFilter, array $dates): int|float|null`,
	 *                            one aggregation over the data source; `$dates` is `{later, earlier, unit}` for
	 *                            DATEDIFF and empty otherwise.
	 *
	 * @return float|null The value, or null when it divides by zero or an aggregation has no value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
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
		$tokens = [];
		$offset = 0;
		while (($match = self::nextMatch(expression: $expression, offset: $offset)) !== null) {
			$offset  += strlen($match[0]);
			$tokens[] = self::token(match: $match);
		}

		if ($tokens === []) {
			throw new InvalidArgumentException('The metric expression is empty');
		}

		return $tokens;
	}//end tokenize()

	/**
	 * The match of the next token at an offset, or null when only whitespace is left.
	 *
	 * @param string $expression The expression.
	 * @param int    $offset     Where the next token starts.
	 *
	 * @return array<int, string|null>|null The match, or null at the end.
	 *
	 * @throws InvalidArgumentException On a character outside the grammar.
	 */
	private static function nextMatch(string $expression, int $offset): ?array {
		if (trim(substr($expression, $offset)) === '') {
			return null;
		}

		if (preg_match(self::TOKEN_PATTERN, $expression, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
			throw new InvalidArgumentException(sprintf('The metric expression cannot be read at "%s"', substr($expression, $offset, 10)));
		}

		return $match;
	}//end nextMatch()

	/**
	 * One token from a match of the tokenizer pattern (unmatched groups are null).
	 *
	 * @param array<int, string|null> $match The match.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function token(array $match): array {
		foreach (self::TOKEN_KINDS as $group => $kind) {
			if ($match[$group] !== null) {
				return [$kind, $match[$group]];
			}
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
		if ($this->peek() !== ['op', $operator]) {
			return false;
		}

		$this->position++;
		return true;
	}//end accept()

	/**
	 * Take the next token when it is of one of these kinds.
	 *
	 * @param array<int, string> $kinds The kinds.
	 *
	 * @return string|null The token's text, or null when it was not taken.
	 */
	private function acceptKind(array $kinds): ?string {
		$next = $this->peek();
		if ($next === null || in_array($next[0], $kinds, true) === false) {
			return null;
		}

		$this->position++;
		return $next[1];
	}//end acceptKind()

	/**
	 * Take the next token, which must be of one of these kinds.
	 *
	 * @param array<int, string> $kinds   The kinds.
	 * @param string             $message The refusal when it is something else.
	 *
	 * @return string The token's text.
	 *
	 * @throws InvalidArgumentException When it is something else.
	 */
	private function take(array $kinds, string $message): string {
		return $this->acceptKind(kinds: $kinds) ?? throw new InvalidArgumentException($message);
	}//end take()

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

		$number = $this->acceptKind(kinds: ['number']);
		if ($number !== null) {
			return ['number' => (float)$number];
		}

		$name = $this->take(kinds: ['name'], message: 'The metric expression ends where a value was expected');

		return $this->parseCall(name: $name);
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
		$special = (self::SPECIAL_CALLS[strtoupper($name)] ?? null);
		if ($special !== null) {
			return $this->$special();
		}

		$metric = self::aggregateOf(name: $name);
		$this->expect(operator: '(');
		if ($metric === 'count') {
			return $this->parseCountArguments();
		}

		$field = $this->take(kinds: ['name'], message: sprintf('%s needs a field', strtoupper($name)));
		$this->expect(operator: ')');

		return ['metric' => $metric, 'field' => $field, 'filter' => []];
	}//end parseCall()

	/**
	 * The arguments of WITHIN, a reference to another section.
	 *
	 * @return array<string, mixed>
	 */
	private function parseWithin(): array {
		return $this->parseSectionCall(name: 'WITHIN');
	}//end parseWithin()

	/**
	 * The arguments of GROUPS, a reference to another section.
	 *
	 * @return array<string, mixed>
	 */
	private function parseGroups(): array {
		return $this->parseSectionCall(name: 'GROUPS');
	}//end parseGroups()

	/**
	 * The aggregate metric a function name calls.
	 *
	 * @param string $name The function name.
	 *
	 * @return string The metric.
	 *
	 * @throws InvalidArgumentException For an unknown function.
	 */
	private static function aggregateOf(string $name): string {
		return self::AGGREGATES[strtoupper($name)] ?? throw new InvalidArgumentException(
			sprintf(
				'Unknown function "%s" in the metric expression; use one of %s, DATEDIFF, DATEDIFF_WORKDAYS, WITHIN, GROUPS',
				$name,
				implode(', ', array_keys(self::AGGREGATES))
			)
		);
	}//end aggregateOf()

	/**
	 * Parse the arguments of COUNT after its opening bracket: `*`, or a field and its condition.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When neither follows.
	 */
	private function parseCountArguments(): array {
		if ($this->accept(operator: '*') === true) {
			$this->expect(operator: ')');
			return ['metric' => 'count', 'field' => null, 'filter' => []];
		}

		$field = $this->take(kinds: ['name'], message: 'COUNT needs a field');

		return $this->parseCountCondition(field: $field);
	}//end parseCountArguments()

	/**
	 * A WITHIN or GROUPS call: the key of another section of the template.
	 *
	 * @param string $name The function name.
	 *
	 * @return array{metric: string, field: string, filter: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When the key is missing.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	private function parseSectionCall(string $name): array {
		$this->expect(operator: '(');
		$key = $this->take(kinds: ['name'], message: sprintf('%s needs the key of a section', strtoupper($name)));
		$this->expect(operator: ')');

		$metric = self::GROUPS;
		if (strtoupper($name) === 'WITHIN') {
			$metric = self::WITHIN;
		}
		return ['metric' => $metric, 'field' => $key, 'filter' => []];
	}//end parseSectionCall()

	/**
	 * The arguments of DATEDIFF: two date fields and an optional unit.
	 *
	 * @return array{metric: string, field: null, filter: array<never, never>, dates: array{later: string, earlier: string, unit: string}}
	 *
	 * @throws InvalidArgumentException When an argument is missing or the unit is unknown.
	 */
	private function parseDateDiff(): array {
		$this->expect(operator: '(');
		$later = $this->take(kinds: ['name'], message: 'DATEDIFF needs two date fields');
		$this->expect(operator: ',');
		$earlier = $this->take(kinds: ['name'], message: 'DATEDIFF needs two date fields');
		$unit    = $this->parseDateDiffUnit();
		$this->expect(operator: ')');

		return [
			'metric' => self::DATEDIFF,
			'field' => null,
			'filter' => [],
			'dates' => ['later' => $later, 'earlier' => $earlier, 'unit' => $unit],
		];
	}//end parseDateDiff()

	/**
	 * The arguments of DATEDIFF_WORKDAYS: two date fields and an optional quoted calendar slug.
	 *
	 * @return array<string, mixed> The DATEDIFF node, its dates carrying the `workdays` unit and the calendar slug or null.
	 *
	 * @throws InvalidArgumentException When an argument is missing or the calendar is bare.
	 */
	private function parseWorkdays(): array {
		$this->expect(operator: '(');
		$later = $this->take(kinds: ['name'], message: 'DATEDIFF_WORKDAYS needs two date fields');
		$this->expect(operator: ',');
		$earlier = $this->take(kinds: ['name'], message: 'DATEDIFF_WORKDAYS needs two date fields');
		$calendar = $this->parseCalendar();
		$this->expect(operator: ')');

		return [
			'metric' => self::DATEDIFF,
			'field' => null,
			'filter' => [],
			'dates' => ['later' => $later, 'earlier' => $earlier, 'unit' => self::WORKDAYS, 'calendar' => $calendar],
		];
	}//end parseWorkdays()

	/**
	 * The optional quoted calendar slug of DATEDIFF_WORKDAYS, null when none is given.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the slug is bare.
	 */
	private function parseCalendar(): ?string {
		if ($this->accept(operator: ',') === false) {
			return null;
		}

		return $this->take(kinds: ['string'], message: 'DATEDIFF_WORKDAYS takes its calendar quoted, as \'nl\'');
	}//end parseCalendar()

	/**
	 * The optional quoted unit of DATEDIFF, `days` when none is given.
	 *
	 * @return string The unit, a key of DATEDIFF_UNITS.
	 *
	 * @throws InvalidArgumentException When the unit is bare or unknown.
	 */
	private function parseDateDiffUnit(): string {
		$unit = 'days';
		if ($this->accept(operator: ',') === true) {
			$unit = strtolower($this->take(kinds: ['string'], message: 'DATEDIFF takes its unit quoted, as \'days\''));
		}

		if (array_key_exists($unit, self::DATEDIFF_UNITS) === false) {
			throw new InvalidArgumentException(
				sprintf('DATEDIFF counts in %s, not "%s"', implode(', ', array_keys(self::DATEDIFF_UNITS)), $unit)
			);
		}

		return $unit;
	}//end parseDateDiffUnit()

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

		$value = $this->take(kinds: ['string', 'number'], message: 'COUNT needs a quoted value after = or !=');
		$this->expect(operator: ')');

		$filterValue = $value;
		if ($negated === true) {
			$filterValue = ['ne' => $value];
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
			return self::aggregated(node: $node, aggregate: $aggregate);
		}

		return self::combined(node: $node, aggregate: $aggregate);
	}//end value()

	/**
	 * The value of an aggregation node, as the aggregator answers it.
	 *
	 * @param array<string, mixed> $node      The aggregation node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null The value, or null when the aggregation has none.
	 */
	private static function aggregated(array $node, callable $aggregate): ?float {
		$result = $aggregate($node['metric'], $node['field'], $node['filter'], ($node['dates'] ?? []));
		if ($result === null) {
			return null;
		}

		return (float)$result;
	}//end aggregated()

	/**
	 * The value of an operator node over its two operands.
	 *
	 * @param array<string, mixed> $node      The operator node.
	 * @param callable             $aggregate The aggregation callback.
	 *
	 * @return float|null The value, or null when an operand has none or it divides by zero.
	 */
	private static function combined(array $node, callable $aggregate): ?float {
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
	}//end combined()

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
