<?php

/**
 * Runs a grouped report section that lists several metrics per group, and
 * answers its groups and its table.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Closure;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A multi-metric section: the queries it sends and the table it answers with.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportGroupedTable and AggregationQuery::create() are stateless static helpers.
 */
final class ReportGroupedSection {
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
	 * Whether the section is a grouped one that lists metrics and so needs a table.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function applies(array $section): bool {
		return ($section['type'] ?? 'grouped') === 'grouped' && ReportGroupedTable::applies(section: $section);
	}//end applies()

	/**
	 * Refuse a malformed metric list before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertValid(array $section): void {
		ReportGroupedTable::metrics(section: $section);
	}//end assertValid()

	/**
	 * The section's groups and table.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, table: array<string, mixed>}
	 *
	 * @throws \InvalidArgumentException When the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(array $section, array $filter): array {
		$metrics = ReportGroupedTable::metrics(section: $section);
		$query   = AggregationQuery::create(
			metric: $metrics[0]['metric'],
			field: $metrics[0]['field'],
			filter: $filter,
			layout: self::layout(section: $section, metrics: $metrics)
		);
		$groups  = (($this->run)($query)['groups'] ?? []);

		return [
			'groups' => $this->firstValueGroups(groups: $groups, metric: $metrics[0]),
			'table'  => ReportGroupedTable::metricsTable(section: $section, groups: $groups),
		];
	}//end data()

	/**
	 * The query layout: grouped by the section's field, with every metric when there is more than one.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $metrics The checked metrics.
	 *
	 * @return AggregationLayout
	 */
	private static function layout(array $section, array $metrics): AggregationLayout {
		$entries = null;
		if (count($metrics) > 1) {
			$entries = array_map(
				static fn (array $entry): array => ['metric' => $entry['metric'], 'field' => $entry['field'], 'as' => $entry['as']],
				$metrics
			);
		}

		return new AggregationLayout(groupBy: ['field' => (string)($section['groupBy'] ?? '')], metrics: $entries);
	}//end layout()

	/**
	 * The groups as `{key, value}` of the first metric, for the writers that read groups.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's groups.
	 * @param array<string, mixed>             $metric The first metric.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function firstValueGroups(array $groups, array $metric): array {
		$out = [];
		foreach ($groups as $group) {
			$value = ($group['value'] ?? ($group['values'][$metric['as']] ?? null));
			$out[] = ['key' => ($group['key'] ?? ''), 'value' => $value];
		}

		return $out;
	}//end firstValueGroups()
}//end class
