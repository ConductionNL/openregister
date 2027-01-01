<?php

/**
 * Runs a total report section that lists several metrics, and answers its one row.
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
 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A `total` section with a `metrics` list: one aggregation per metric, answered as one table row with no group column.
 *
 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportGroupedTable and AggregationQuery::grouped() are stateless static helpers.
 */
final class ReportTotalSection {
	/**
	 * The functions a total's metric list cannot read: another section's counts and the percentiles.
	 */
	private const UNREADABLE = [ReportMetricExpression::WITHIN, ReportMetricExpression::GROUPS, ReportMetricExpression::PERCENTILE];

	/**
	 * Constructor.
	 *
	 * @param Closure $run Runs an AggregationQuery with the caller's rights and answers the runner's envelope.
	 */
	public function __construct(
		private readonly Closure $run,
	) {
	}//end __construct()

	/**
	 * Whether the section is a total one that lists metrics.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
	 */
	public function applies(array $section): bool {
		return ($section['type'] ?? 'grouped') === 'total' && ReportGroupedTable::applies(section: $section);
	}//end applies()

	/**
	 * Refuse a total section whose metric list is malformed or holds an expression that cannot be read, before anything is read.
	 *
	 * @param array<string, mixed> $section The section; any other section is left alone.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the metrics are malformed or an expression cannot be read.
	 *
	 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
	 */
	public static function assertSection(array $section): void {
		if (($section['type'] ?? 'grouped') === 'total' && ReportGroupedTable::applies(section: $section) === true) {
			ReportGroupedTable::metrics(section: $section);
		}
	}//end assertSection()

	/**
	 * The section's one group and its one-row table.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>, groupCount: int}
	 *
	 * @throws InvalidArgumentException When the metrics are malformed or a metric needs more than a total can read.
	 *
	 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
	 */
	public function data(array $section, array $filter): array {
		$metrics = ReportGroupedTable::metrics(section: $section);
		$columns = [];
		$row     = [];
		foreach ($metrics as $metric) {
			$columns[] = $metric['label'];
			$row[]     = $this->valueOf(metric: $metric, filter: $filter);
		}

		return [
			'groups'     => [['key' => (string)($section['title'] ?? 'Total'), 'value' => ($row[0] ?? null)]],
			'table'      => ['columns' => $columns, 'rows' => [$row]],
			'groupCount' => 1,
		];
	}//end data()

	/**
	 * One metric's value over the filter.
	 *
	 * @param array<string, mixed> $metric The checked metric.
	 * @param array<string, mixed> $filter The source filter.
	 *
	 * @return int|float|null
	 *
	 * @throws InvalidArgumentException When an expression needs more than a total can read.
	 */
	private function valueOf(array $metric, array $filter): int|float|null {
		if ($metric['metric'] !== ReportGroupedTable::EXPRESSION) {
			return $this->aggregate(call: ['metric' => $metric['metric'], 'field' => $metric['field'], 'filter' => $filter]);
		}

		$value = $this->evaluated(expression: $metric['expression'], filter: $filter);
		if ($value === null) {
			return null;
		}

		return round($value, (int)$metric['decimals']);
	}//end valueOf()

	/**
	 * A calculated expression over ungrouped aggregations.
	 *
	 * @param string               $expression The expression.
	 * @param array<string, mixed> $filter     The source filter.
	 *
	 * @return float|null
	 *
	 * @throws InvalidArgumentException When it needs more than a total can read.
	 */
	private function evaluated(string $expression, array $filter): ?float {
		return (new ReportMetricExpression(expression: $expression))->evaluate(
			aggregate: function (string $name, ?string $field, array $extra, array $dates) use ($filter): int|float {
				if ($dates !== [] || in_array($name, self::UNREADABLE, true) === true) {
					throw new InvalidArgumentException(sprintf('The `%s` function cannot be used in a total section\'s metric list.', $name));
				}

				return $this->aggregate(call: ['metric' => $name, 'field' => $field, 'filter' => array_merge($filter, $extra)]);
			}
		);
	}//end evaluated()

	/**
	 * One ungrouped aggregation.
	 *
	 * @param array{metric: string, field: string|null, filter: array<string, mixed>} $call The metric, its field and the filter.
	 *
	 * @return int|float
	 */
	private function aggregate(array $call): int|float {
		$query = AggregationQuery::grouped(metric: $call['metric'], field: $call['field'], filter: $call['filter'], groupBy: null);

		return self::scalarOf(result: ($this->run)($query));
	}//end aggregate()

	/**
	 * The single value of an ungrouped run.
	 *
	 * @param array<string, mixed> $result The runner's envelope.
	 *
	 * @return int|float
	 *
	 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
	 */
	public static function scalarOf(array $result): int|float {
		$value = ($result['value'] ?? $result['count'] ?? 0);
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end scalarOf()
}//end class
