<?php

/**
 * ReportObjectMetrics — the calculated-metric calls answered per object.
 *
 * DATEDIFF, SUMPRODUCT, MEDIAN and P<n>, and a histogram section, cannot be
 * answered by the aggregation runner, which gives one number per column: they
 * read the section's objects with the caller's rights and work per object.
 * This bundle hands each call to its reader, so a section query needs one
 * collaborator for all of them.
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

/**
 * Answers DATEDIFF and SUMPRODUCT through their per-object readers.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportObjectMetrics {
	/**
	 * Constructor.
	 *
	 * @param ReportDateDifference $dates    Answers DATEDIFF.
	 * @param ReportFieldProduct   $products Answers SUMPRODUCT.
	 */
	public function __construct(
		private readonly ReportDateDifference $dates,
		private readonly ReportFieldProduct $products,
	) {
	}//end __construct()

	/**
	 * The answer to a DATEDIFF or SUMPRODUCT call, or null when it has none.
	 *
	 * The call names ReportMetricExpression::DATEDIFF or ::SUMPRODUCT, the section filter
	 * narrowed to the period, and its arguments: `{later, earlier, unit}` for DATEDIFF,
	 * `{factors}` for SUMPRODUCT.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{metric, filter, args}`.
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a property.
	 * @throws \InvalidArgumentException When the arguments or the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function answer(ReportSectionSource $source, array $call): ?float {
		if ($call['metric'] === ReportMetricExpression::SUMPRODUCT) {
			return $this->products->sum(source: $source, call: $call);
		}

		if ($call['metric'] === ReportMetricExpression::PERCENTILE) {
			return $this->dates->percentileFor(source: $source, read: $call);
		}

		return $this->dates->average(source: $source, filter: $call['filter'], dates: $call['args']);
	}//end answer()

	/**
	 * The count of a histogram section's objects per bucket, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, value: the section, with its field or dates and its buckets}`.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @throws \InvalidArgumentException When nothing is named, or the bounds are not ascending numbers.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function histogram(ReportSectionSource $source, array $read): array {
		return $this->dates->histogramFor(source: $source, read: $read);
	}//end histogram()
}//end class
