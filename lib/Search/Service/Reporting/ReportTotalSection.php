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
	 * Refuse a malformed metric list, or an expression that does not parse, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the metrics are malformed or an expression cannot be read.
	 *
	 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
	 */
	public function assertValid(array $section): void {
		ReportGroupedTable::metrics(section: $section);
	}//end assertValid()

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
			return $this->aggregate(metric: $metric['metric'], field: $metric['field'], filter: $filter);
		}

		$value = (new ReportMetricExpression(expression: $metric['expression']))->evaluate(
			aggregate: function (string $name, ?string $field, array $extra, array $dates) use ($filter): int|float|null {
				if ($dates !== [] || in_array($name, [ReportMetricExpression::WITHIN, ReportMetricExpression::GROUPS], true) === true) {
					throw new InvalidArgumentException(sprintf('The `%s` function cannot be used in a total section\'s metric list.', $name));
				}

				return $this->aggregate(metric: $name, field: $field, filter: array_merge($filter, $extra));
			}
		);

		if ($value === null) {
			return null;
		}

		return round($value, (int)$metric['decimals']);
	}//end valueOf()

	/**
	 * One ungrouped aggregation.
	 *
	 * @param string               $metric The aggregate metric.
	 * @param string|null          $field  Its field.
	 * @param array<string, mixed> $filter The filter.
	 *
	 * @return int|float
	 */
	private function aggregate(string $metric, ?string $field, array $filter): int|float {
		$result = ($this->run)(AggregationQuery::grouped(metric: $metric, field: $field, filter: $filter, groupBy: null));
		$value  = ($result['value'] ?? $result['count'] ?? 0);
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end aggregate()
}//end class
