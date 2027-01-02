<?php

/**
 * The calls of a metric expression whose arguments are names, not expressions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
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
 * Parses DATEDIFF, SUMPRODUCT, SUMEXPR, WITHIN, GROUPS, MEDIAN and P<n> from a cursor standing after the function name.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricCalls {

	/**
	 * Calls read from this cursor.
	 *
	 * @param ReportMetricCursor $cursor The cursor, shared with the expression's own parser.
	 */
	public function __construct(private readonly ReportMetricCursor $cursor) {
	}//end __construct()

	/**
	 * Parse the call, or null when the name is none of these functions.
	 *
	 * @param string $name The function name.
	 *
	 * @return array<string, mixed>|null The call's node.
	 *
	 * @throws InvalidArgumentException For bad arguments.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function parse(string $name): ?array {
		return match (strtoupper($name)) {
			'DATEDIFF' => $this->parseDateDiff(),
			'SUMPRODUCT' => $this->parseSumProduct(),
			'SUMEXPR' => $this->parseSumExpression(),
			'WITHIN', 'GROUPS' => $this->parseSectionCall(name: $name),
			default => $this->parsePercentile(name: $name),
		};
	}//end parse()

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
		$this->cursor->expect(operator: '(');
		$key = $this->cursor->take(kinds: ['name'], message: sprintf('%s needs the key of a section', strtoupper($name)));
		$this->cursor->expect(operator: ')');

		$metric = ReportMetricExpression::GROUPS;
		if (strtoupper($name) === 'WITHIN') {
			$metric = ReportMetricExpression::WITHIN;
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
		$this->cursor->expect(operator: '(');
		$later = $this->cursor->take(kinds: ['name'], message: 'DATEDIFF needs two date fields');
		$this->cursor->expect(operator: ',');
		$earlier = $this->cursor->take(kinds: ['name'], message: 'DATEDIFF needs two date fields');
		$unit    = $this->parseDateDiffUnit();
		$this->cursor->expect(operator: ')');

		return [
			'metric' => ReportMetricExpression::DATEDIFF,
			'field' => null,
			'filter' => [],
			'dates' => ['later' => $later, 'earlier' => $earlier, 'unit' => $unit],
		];
	}//end parseDateDiff()

	/**
	 * The arguments of SUMPRODUCT: two number fields.
	 *
	 * @return array{metric: string, field: null, filter: array<never, never>, dates: array{factors: array{0: string, 1: string}}}
	 *
	 * @throws InvalidArgumentException When a field is missing or not a field.
	 */
	private function parseSumProduct(): array {
		$this->cursor->expect(operator: '(');
		$first = $this->cursor->take(kinds: ['name'], message: 'SUMPRODUCT needs two number fields');
		$this->cursor->expect(operator: ',');
		$second = $this->cursor->take(kinds: ['name'], message: 'SUMPRODUCT needs two number fields');
		$this->cursor->expect(operator: ')');

		return ['metric' => ReportMetricExpression::SUMPRODUCT, 'field' => null, 'filter' => [], 'dates' => ['factors' => [$first, $second]]];
	}//end parseSumProduct()

	/**
	 * The argument of SUMEXPR: a per-object expression up to its matching bracket.
	 *
	 * @return array{metric: string, field: null, filter: array<never, never>, dates: array{expression: ReportObjectExpression}}
	 *
	 * @throws InvalidArgumentException When the bracket is not closed or the expression does not parse.
	 */
	private function parseSumExpression(): array {
		$this->cursor->expect(operator: '(');
		$inner = $this->cursor->takeBracketed();
		$this->cursor->expect(operator: ')');

		return [
			'metric' => ReportMetricExpression::SUMEXPR,
			'field' => null,
			'filter' => [],
			'dates' => ['expression' => new ReportObjectExpression(tokens: $inner)],
		];
	}//end parseSumExpression()

	/**
	 * The optional quoted unit of DATEDIFF, `days` when none is given.
	 *
	 * @return string The unit, a key of ReportMetricExpression::DATEDIFF_UNITS.
	 *
	 * @throws InvalidArgumentException When the unit is bare or unknown.
	 */
	private function parseDateDiffUnit(): string {
		$unit = 'days';
		if ($this->cursor->accept(operator: ',') === true) {
			$unit = strtolower($this->cursor->take(kinds: ['string'], message: 'DATEDIFF takes its unit quoted, as \'days\''));
		}

		ReportMetricExpression::DATEDIFF_UNITS[$unit] ?? throw new InvalidArgumentException(
			sprintf('DATEDIFF counts in %s, not "%s"', implode(', ', array_keys(ReportMetricExpression::DATEDIFF_UNITS)), $unit)
		);

		return $unit;
	}//end parseDateDiffUnit()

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

		$this->cursor->expect(operator: '(');
		$argument = $this->cursor->take(kinds: ['name'], message: 'A percentile needs a field or a DATEDIFF');
		$node     = ['metric' => ReportMetricExpression::PERCENTILE, 'field' => $argument, 'filter' => [], 'dates' => [], 'rank' => $rank];
		if (strtoupper($argument) === 'DATEDIFF') {
			$node = ['field' => null, 'dates' => $this->parseDateDiff()['dates']] + $node;
		}

		$this->cursor->expect(operator: ')');

		return $node;
	}//end parsePercentile()
}//end class
