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
 *             | (COUNT_DISTINCT | SUM | AVG | MIN | MAX) "(" field ")"
 *             | (SUM | AVG | MIN | MAX) "(" field "," field ("=" | "!=") string ")"
 *             | DATEDIFF "(" field "," field ["," unit] ")"
 *             | SUMPRODUCT "(" field "," field ")"
 *             | SUMEXPR "(" object-expression ")"
 *             | DATEDIFF_WORKDAYS "(" field "," field ["," calendar] ")"
 *             | ANNUALISE "(" expr ["," period] ")"
 *             | (MEDIAN | P<n>) "(" field | DATEDIFF(...) ")"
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
 * time. An object missing either date does not count. `TODAY` as a date
 * field is the moment of the run, so `DATEDIFF(TODAY, startedAt)` is an age.
 *
 * `SUM(total, status!='refunded')` is the sum of the objects that meet the condition, so
 * `SUM(total, status!='refunded') - SUM(total, status='refunded')` nets refunds against sales, per group too.
 *
 * `MEDIAN(x)` and `P90(x)` (any `P1` to `P99`) are percentiles of a numeric
 * field or of a DATEDIFF over the source's objects, interpolated linearly.
 *
 * `SUMPRODUCT(position, impressions)` is the sum, over the source's objects,
 * of the first field times the second. Divided by `SUM(impressions)` it is the
 * impressions-weighted mean position. An object missing either number adds
 * nothing.
 *
 * `SUMEXPR(distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate))`
 * is the sum, over the source's objects, of an arithmetic expression over each
 * object's own fields (see ReportObjectExpression). An object whose value is
 * empty adds nothing.
 *
 * `DATEDIFF_WORKDAYS(closedAt, startedAt)` counts the working days after the
 * second date up to and including the first, on the instance's working
 * calendar (weekends and the holidays an administrator configured), or on
 * the calendar whose slug is the quoted third argument. Friday to the next
 * Tuesday with Monday a holiday is 1.
 *
 * `ANNUALISE(SUM(monthlyAmount))` is a recurring amount per year: the inner
 * value times 12 for a `'month'` (the default), 4 for a `'quarter'` and 52
 * for a `'week'`. `SUM(hours) * AVG(rate)` is an amount times a rate; the
 * section rounds the result to its decimals, so `decimals: 2` is to the cent.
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
	private const AGGREGATES = [
		'COUNT'          => 'count',
		'COUNT_DISTINCT' => 'count_distinct',
		'SUM'            => 'sum',
		'AVG'            => 'avg',
		'MIN'            => 'min',
		'MAX'            => 'max',
	];

	/**
	 * The metric name of a DATEDIFF call, as `evaluate()` hands it to the aggregator.
	 */
	public const DATEDIFF = 'datediff';

	/**
	 * The metric name of a SUMPRODUCT call, as `evaluate()` hands it to the aggregator.
	 */
	public const SUMPRODUCT = 'sumproduct';

	/**
	 * The metric name of a SUMEXPR call, as `evaluate()` hands it to the aggregator.
	 */
	public const SUMEXPR = 'sumexpr';

	/**
	 * The metric name of a MEDIAN or P<n> call; its rank is the fifth argument of the aggregator.
	 */
	public const PERCENTILE = 'percentile';

	/**
	 * The metric name of a WITHIN call: the size of a named section's key set.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public const WITHIN = 'within';

	/**
	 * The metric name of a GROUPS call: the number of groups a named section kept.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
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
	 * The periods ANNUALISE scales from, by how many fit in a year.
	 *
	 * @var array<string, int>
	 */
	public const ANNUALISE_PERIODS = ['month' => 12, 'quarter' => 4, 'week' => 52];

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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricTokens is a stateless tokenizer over its argument; there is nothing to inject.
	 */
	public function __construct(string $expression) {
		$this->tokens = ReportMetricTokens::of(expression: $expression);
		$this->position = 0;
		$this->tree = $this->parseExpression();
		if ($this->position !== count($this->tokens)) {
			throw new InvalidArgumentException(sprintf('Unexpected "%s" in the metric expression', $this->tokens[$this->position][1]));
		}
	}//end __construct()

	/**
	 * The value, with every aggregation answered by `$aggregate`.
	 *
	 * @param callable $aggregate `fn(string $metric, ?string $field, array $extraFilter, array $dates, ?int $rank): int|float|null`,
	 *                            one aggregation over the data source; `$dates` is `{later, earlier, unit}` for
	 *                            DATEDIFF (and a percentile of one), `{factors: [field, field]}` for SUMPRODUCT,
	 *                            `{expression: ReportObjectExpression}` for SUMEXPR and empty otherwise; `$rank` is a
	 *                            percentile's rank.
	 *
	 * @return float|null The value, or null when it divides by zero or an aggregation has no value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricTree is a stateless calculator over the parsed tree.
	 */
	public function evaluate(callable $aggregate): ?float {
		return ReportMetricTree::valueOf(node: $this->tree, aggregate: $aggregate);
	}//end evaluate()

	/**
	 * The fields the conditions of its SUM, AVG, MIN and MAX read, such as `status` in `SUM(total, status='paid')`.
	 *
	 * COUNT's condition is left out: it has always been passed on as written.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function conditionFields(): array {
		return self::filterFields(node: $this->tree);
	}//end conditionFields()

	/**
	 * The condition fields in a parsed node and everything under it.
	 *
	 * @param array<mixed> $node The node.
	 *
	 * @return array<int, string>
	 */
	private static function filterFields(array $node): array {
		if (($node['metric'] ?? null) === 'count') {
			unset($node['filter']);
		}

		$fields = [];
		foreach ($node as $key => $child) {
			$fields = array_merge($fields, self::fieldsUnder(key: $key, child: $child));
		}

		return array_values(array_unique($fields));
	}//end filterFields()

	/**
	 * The condition fields one entry of a node holds: its own filter's keys, or those of the nodes under it.
	 *
	 * @param int|string $key   The entry's key.
	 * @param mixed      $child The entry.
	 *
	 * @return array<int, string>
	 */
	private static function fieldsUnder(int|string $key, mixed $child): array {
		if (is_array($child) === false) {
			return [];
		}

		if ($key === 'filter') {
			return array_map('strval', array_keys($child));
		}

		return self::filterFields(node: $child);
	}//end fieldsUnder()

	/**
	 * The value per group of `groupBy`, each aggregation run once, grouped.
	 *
	 * @param callable             $run     `fn(string $metric, ?string $field, array $extraFilter, string $groupBy): array`, a grouped run's groups.
	 * @param array<string, mixed> $section The section, for `groupBy` and `decimals`.
	 *
	 * @return array<int, array{key: string, value: float|null}>
	 *
	 * @throws InvalidArgumentException When the expression uses DATEDIFF, SUMPRODUCT, SUMEXPR, WITHIN or GROUPS.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function groupedValues(callable $run, array $section): array {
		$groups = new ReportMetricGroups(run: $run(...), groupBy: (string)($section['groupBy'] ?? ''));
		return $groups->values(expression: $this, decimals: max(0, min(6, (int)($section['decimals'] ?? 1))));
	}//end groupedValues()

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
		if (in_array(($next[0] ?? null), $kinds, true) === false) {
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
		$node = $this->parsePrefixed();
		if ($node !== null) {
			return $node;
		}

		$number = $this->acceptKind(kinds: ['number']);
		if ($number !== null) {
			return ['number' => (float)$number];
		}

		$name = $this->take(kinds: ['name'], message: 'The metric expression ends where a value was expected');

		return $this->parseCall(name: $name);
	}//end parseFactor()

	/**
	 * Parse a bracketed expression or a negation, or null when neither follows.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws InvalidArgumentException When the bracketed expression does not parse.
	 */
	private function parsePrefixed(): ?array {
		if ($this->accept(operator: '(') === true) {
			$node = $this->parseExpression();
			$this->expect(operator: ')');
			return $node;
		}

		if ($this->accept(operator: '-') === true) {
			return ['op' => '-', 'left' => ['number' => 0.0], 'right' => $this->parseFactor()];
		}

		return null;
	}//end parsePrefixed()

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
		return ($this->parseNamedCall(name: $name) ?? $this->parseAggregateCall(name: $name));
	}//end parseCall()

	/**
	 * Parse a call that is not an aggregate: DATEDIFF, DATEDIFF_WORKDAYS, SUMPRODUCT, SUMEXPR, ANNUALISE, WITHIN, GROUPS, MEDIAN or P<n>.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>|null The call, or null when the name is none of these.
	 *
	 * @throws InvalidArgumentException For bad arguments.
	 */
	private function parseNamedCall(string $name): ?array {
		return match (strtoupper($name)) {
			'DATEDIFF' => $this->parseDateDiff(),
			'DATEDIFF_WORKDAYS' => $this->parseWorkdays(),
			'SUMPRODUCT' => $this->parseSumProduct(),
			'SUMEXPR' => $this->parseSumExpression(),
			'ANNUALISE' => $this->parseAnnualise(),
			'WITHIN', 'GROUPS' => $this->parseSectionCall(name: $name),
			default => $this->parsePercentile(name: $name),
		};
	}//end parseNamedCall()

	/**
	 * Parse the arguments of an aggregate: COUNT, SUM, AVG, MIN or MAX.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException For an unknown function or bad arguments.
	 */
	private function parseAggregateCall(string $name): array {
		$metric = self::aggregateOf(name: $name);
		$this->expect(operator: '(');
		if ($metric === 'count') {
			return $this->parseCountArguments();
		}

		$field = $this->take(kinds: ['name'], message: sprintf('%s needs a field', strtoupper($name)));
		$filter = [];
		if ($this->accept(operator: ',') === true) {
			// The condition, like COUNT's: `SUM(total, status!='refunded')`.
			$filter = $this->parseFilterCondition(function: $name);
		}

		$this->expect(operator: ')');

		return ['metric' => $metric, 'field' => $field, 'filter' => $filter];
	}//end parseAggregateCall()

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
				'Unknown function "%s" in the metric expression; use one of %s, '
				.'DATEDIFF, DATEDIFF_WORKDAYS, SUMPRODUCT, SUMEXPR, ANNUALISE, MEDIAN, P<n>, WITHIN, GROUPS',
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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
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
	 * The arguments of SUMPRODUCT: two number fields.
	 *
	 * @return array{metric: string, field: null, filter: array<never, never>, dates: array{factors: array{0: string, 1: string}}}
	 *
	 * @throws InvalidArgumentException When a field is missing or not a field.
	 */
	private function parseSumProduct(): array {
		$this->expect(operator: '(');
		$first = $this->take(kinds: ['name'], message: 'SUMPRODUCT needs two number fields');
		$this->expect(operator: ',');
		$second = $this->take(kinds: ['name'], message: 'SUMPRODUCT needs two number fields');
		$this->expect(operator: ')');

		return ['metric' => self::SUMPRODUCT, 'field' => null, 'filter' => [], 'dates' => ['factors' => [$first, $second]]];
	}//end parseSumProduct()

	/**
	 * The argument of SUMEXPR: a per-object expression up to its matching bracket.
	 *
	 * @return array{metric: string, field: null, filter: array<never, never>, dates: array{expression: ReportObjectExpression}}
	 *
	 * @throws InvalidArgumentException When the bracket is not closed or the expression does not parse.
	 */
	private function parseSumExpression(): array {
		$this->expect(operator: '(');
		$start = $this->position;
		$depth = 0;
		while (($next = $this->peek()) !== null && ($next !== ['op', ')'] || $depth > 0)) {
			$depth += (int) ($next === ['op', '(']) - (int) ($next === ['op', ')']);
			$this->position++;
		}

		$inner = array_slice($this->tokens, $start, ($this->position - $start));
		$this->expect(operator: ')');

		return ['metric' => self::SUMEXPR, 'field' => null, 'filter' => [], 'dates' => ['expression' => new ReportObjectExpression(tokens: $inner)]];
	}//end parseSumExpression()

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

		self::DATEDIFF_UNITS[$unit] ?? throw new InvalidArgumentException(
			sprintf('DATEDIFF counts in %s, not "%s"', implode(', ', array_keys(self::DATEDIFF_UNITS)), $unit)
		);

		return $unit;
	}//end parseDateDiffUnit()

	/**
	 * The arguments of ANNUALISE: an expression and an optional quoted period.
	 *
	 * @return array{op: string, left: array<string, mixed>, right: array{number: float}}
	 *
	 * @throws InvalidArgumentException When the period is bare or unknown.
	 */
	private function parseAnnualise(): array {
		$this->expect(operator: '(');
		$inner = $this->parseExpression();
		$period = 'month';
		if ($this->accept(operator: ',') === true) {
			$period = strtolower($this->take(kinds: ['string'], message: 'ANNUALISE takes its period quoted, as \'month\''));
		}

		$this->expect(operator: ')');
		$factor = self::ANNUALISE_PERIODS[$period] ?? throw new InvalidArgumentException(
			sprintf('ANNUALISE scales from %s, not "%s"', implode(', ', array_keys(self::ANNUALISE_PERIODS)), $period)
		);

		return ['op' => '*', 'left' => $inner, 'right' => ['number' => (float)$factor]];
	}//end parseAnnualise()

	/**
	 * The argument of MEDIAN or P<n>: a field, or a DATEDIFF; null for any other name.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>|null Null when the name is not MEDIAN or P<n>.
	 *
	 * @throws InvalidArgumentException When neither follows.
	 */
	private function parsePercentile(string $name): ?array {
		$rank = (new ReportDistribution())->rankOf(name: $name);
		if ($rank === null) {
			return null;
		}

		$this->expect(operator: '(');
		$argument = $this->take(kinds: ['name'], message: 'A percentile needs a field or a DATEDIFF');
		$node = ['metric' => self::PERCENTILE, 'field' => $argument, 'filter' => [], 'dates' => [], 'rank' => $rank];
		if (strtoupper($argument) === 'DATEDIFF') {
			$node = ['field' => null, 'dates' => $this->parseDateDiff()['dates']] + $node;
		}

		$this->expect(operator: ')');

		return $node;
	}//end parsePercentile()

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
	 * Parse the `field = 'value'` or `field != 'value'` condition after the comma of a SUM, AVG, MIN or MAX.
	 *
	 * @param string $function The function name, for the refusal.
	 *
	 * @return array<string, mixed> The filter, `[field => value]` or `[field => ['ne' => value]]`.
	 *
	 * @throws InvalidArgumentException When the condition is not one.
	 */
	private function parseFilterCondition(string $function): array {
		$field = $this->take(kinds: ['name'], message: sprintf('%s needs a field to filter on after the comma', strtoupper($function)));
		$negated = $this->accept(operator: '!=');
		if ($negated === false) {
			$this->expect(operator: '=');
		}

		$value = $this->take(kinds: ['string', 'number'], message: sprintf('%s needs a quoted value after = or !=', strtoupper($function)));

		$filterValue = $value;
		if ($negated === true) {
			$filterValue = ['ne' => $value];
		}

		return [$field => $filterValue];
	}//end parseFilterCondition()
}//end class
