<?php

/**
 * OpenRegister ReportSeriesSection
 *
 * A report's series section: a count per interval of the period, every interval present.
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

use Closure;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Counts a series section through the aggregation runner's time series.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSeriesSection {

	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The query validator and the runner's schema lookup.
	 * @param Closure                       $run      Runs a query for a source: `fn (ReportSectionSource, AggregationQuery): array`.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly Closure $run,
	) {
	}//end __construct()

	/**
	 * A series section: one labelled bucket per interval of the period, none missing.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, period}`: the section and the ReportPeriod.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function groups(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$period = $call['period'];
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$range = ['from' => $period->from, 'to' => $period->exclusiveEnd()];
		$query = $this->seriesQuery(source: $source, gap: $gap, range: $range);

		return $period->labelledSeries(groups: (($this->run)($source, $query)['groups'] ?? []), gap: $gap);
	}//end groups()

	/**
	 * The validated count-per-interval query of a series section.
	 *
	 * @param ReportSectionSource               $source Where the section counts.
	 * @param string                            $gap    The interval.
	 * @param array{from: mixed, to: mixed}     $range  The period, its end exclusive.
	 *
	 * @return AggregationQuery The query.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function seriesQuery(ReportSectionSource $source, string $gap, array $range): AggregationQuery {
		return $this->services->validator->validate(
			input: [
				'field' => $source->dateField,
				'interval' => $gap,
				'from' => $range['from'],
				'to' => $range['to'],
				'metric' => AggregationQuery::METRIC_COUNT,
				'metricField' => null,
				'filter' => $source->filter,
				'cumulative' => false,
			],
			schema: $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)
		);
	}//end seriesQuery()
}//end class
