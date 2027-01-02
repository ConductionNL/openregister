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
	 * The parser's place in the tokens, while parsing.
	 *
	 * @var ReportMetricCursor
	 */
	private ReportMetricCursor $cursor;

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
		$this->cursor = new ReportMetricCursor(tokens: ReportMetricTokens::of(expression: $expression));
		$this->tree   = $this->parseExpression();
		$this->cursor->assertEnd();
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
	 * Parse `term (("+" | "-") term)*`.
	 *
	 * @return array<string, mixed>
	 */
	private function parseExpression(): array {
		$node = $this->parseTerm();
		while (true) {
			if ($this->cursor->accept(operator: '+') === true) {
				$node = ['op' => '+', 'left' => $node, 'right' => $this->parseTerm()];
				continue;
			}

			if ($this->cursor->accept(operator: '-') === true) {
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
			if ($this->cursor->accept(operator: '*') === true) {
				$node = ['op' => '*', 'left' => $node, 'right' => $this->parseFactor()];
				continue;
			}

			if ($this->cursor->accept(operator: '/') === true) {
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

		$number = $this->cursor->acceptKind(kinds: ['number']);
		if ($number !== null) {
			return ['number' => (float)$number];
		}

		$name = $this->cursor->take(kinds: ['name'], message: 'The metric expression ends where a value was expected');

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
		if ($this->cursor->accept(operator: '(') === true) {
			$node = $this->parseExpression();
			$this->cursor->expect(operator: ')');
			return $node;
		}

		if ($this->cursor->accept(operator: '-') === true) {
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
	 * Parse a call that is not an aggregate: DATEDIFF, SUMPRODUCT, SUMEXPR, ANNUALISE, WITHIN, GROUPS, MEDIAN or P<n>.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>|null The call, or null when the name is none of these.
	 *
	 * @throws InvalidArgumentException For bad arguments.
	 */
	private function parseNamedCall(string $name): ?array {
		if (strtoupper($name) === 'ANNUALISE') {
			return $this->parseAnnualise();
		}

		return (new ReportMetricCalls(cursor: $this->cursor))->parse(name: $name);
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
		$this->cursor->expect(operator: '(');
		if ($metric === 'count') {
			return $this->parseCountArguments();
		}

		$field = $this->cursor->take(kinds: ['name'], message: sprintf('%s needs a field', strtoupper($name)));
		$filter = [];
		if ($this->cursor->accept(operator: ',') === true) {
			// The condition, like COUNT's: `SUM(total, status!='refunded')`.
			$filter = $this->parseFilterCondition(function: $name);
		}

		$this->cursor->expect(operator: ')');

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
				'Unknown function "%s" in the metric expression; use one of %s, DATEDIFF, SUMPRODUCT, SUMEXPR, ANNUALISE, MEDIAN, P<n>, WITHIN, GROUPS',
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
		if ($this->cursor->accept(operator: '*') === true) {
			$this->cursor->expect(operator: ')');
			return ['metric' => 'count', 'field' => null, 'filter' => []];
		}

		$field = $this->cursor->take(kinds: ['name'], message: 'COUNT needs a field');

		return $this->parseCountCondition(field: $field);
	}//end parseCountArguments()

	/**
	 * The arguments of ANNUALISE: an expression and an optional quoted period.
	 *
	 * @return array{op: string, left: array<string, mixed>, right: array{number: float}}
	 *
	 * @throws InvalidArgumentException When the period is bare or unknown.
	 */
	private function parseAnnualise(): array {
		$this->cursor->expect(operator: '(');
		$inner = $this->parseExpression();
		$period = 'month';
		if ($this->cursor->accept(operator: ',') === true) {
			$period = strtolower($this->cursor->take(kinds: ['string'], message: 'ANNUALISE takes its period quoted, as \'month\''));
		}

		$this->cursor->expect(operator: ')');
		$factor = self::ANNUALISE_PERIODS[$period] ?? throw new InvalidArgumentException(
			sprintf('ANNUALISE scales from %s, not "%s"', implode(', ', array_keys(self::ANNUALISE_PERIODS)), $period)
		);

		return ['op' => '*', 'left' => $inner, 'right' => ['number' => (float)$factor]];
	}//end parseAnnualise()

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
		$negated = $this->cursor->accept(operator: '!=');
		if ($negated === false) {
			$this->cursor->expect(operator: '=');
		}

		$value = $this->cursor->take(kinds: ['string', 'number'], message: 'COUNT needs a quoted value after = or !=');
		$this->cursor->expect(operator: ')');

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
		$field = $this->cursor->take(kinds: ['name'], message: sprintf('%s needs a field to filter on after the comma', strtoupper($function)));
		$negated = $this->cursor->accept(operator: '!=');
		if ($negated === false) {
			$this->cursor->expect(operator: '=');
		}

		$value = $this->cursor->take(kinds: ['string', 'number'], message: sprintf('%s needs a quoted value after = or !=', strtoupper($function)));

		$filterValue = $value;
		if ($negated === true) {
			$filterValue = ['ne' => $value];
		}

		return [$field => $filterValue];
	}//end parseFilterCondition()
}//end class
