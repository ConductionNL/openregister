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

use InvalidArgumentException;

/**
 * Answers DATEDIFF, SUMPRODUCT and status history sections through their per-object readers.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportObjectMetrics {
	/**
	 * Constructor.
	 *
	 * @param ReportDateDifference $dates    Answers DATEDIFF.
	 * @param ReportFieldProduct   $products Answers SUMPRODUCT.
	 * @param ReportStatusHistory|null $history Answers a section over a status history; without it such a section is refused.
	 * @param ReportExpressionSum|null $expressions Answers SUMEXPR; without it SUMEXPR is refused.
	 */
	public function __construct(
		private readonly ReportDateDifference $dates,
		private readonly ReportFieldProduct $products,
		private readonly ?ReportStatusHistory $history = null,
		private readonly ?ReportExpressionSum $expressions = null,
	) {
	}//end __construct()

	/**
	 * The SUMPRODUCT of two number fields per value of `groupBy`, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $call    `{filter, args: {factors}}`.
	 * @param string               $groupBy The field the groups are on.
	 *
	 * @return array<string, float> The sum by group key.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a property.
	 * @throws \InvalidArgumentException When the arguments or the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function productsByGroup(ReportSectionSource $source, array $call, string $groupBy): array {
		return $this->products->sumByGroup(source: $source, call: $call, groupBy: $groupBy);
	}//end productsByGroup()

	/**
	 * The answer to a DATEDIFF or SUMPRODUCT call, or null when it has none.
	 *
	 * The call names ReportMetricExpression::DATEDIFF or ::SUMPRODUCT, the section filter
	 * narrowed to the period, and its arguments: `{later, earlier, unit}` for DATEDIFF,
	 * `{factors}` for SUMPRODUCT, `{expression}` for SUMEXPR, and for SUMEXPR the `period`.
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
		return match ($call['metric']) {
			ReportMetricExpression::SUMEXPR => $this->expressionSum(source: $source, call: $call),
			ReportMetricExpression::SUMPRODUCT => $this->products->sum(source: $source, call: $call),
			ReportMetricExpression::PERCENTILE => $this->dates->percentileFor(source: $source, read: $call),
			ReportMetricExpression::OBJECT_AGGREGATE => $this->objectAggregate(source: $source, call: $call),
			default => $this->dates->average(source: $source, call: $call),
		};
	}//end answer()

	/**
	 * The SUMEXPR of a calculated metric, refused when no expression reader is wired.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   The SUMEXPR call.
	 *
	 * @return float|null
	 *
	 * @throws InvalidArgumentException When SUMEXPR is not wired.
	 */
	private function expressionSum(ReportSectionSource $source, array $call): ?float {
		if ($this->expressions === null) {
			throw new InvalidArgumentException('SUMEXPR is not available here');
		}

		return $this->expressions->sum(source: $source, call: $call);
	}//end expressionSum()

	/**
	 * COUNT, SUM, AVG, MIN or MAX of a field over the section's objects, read per object.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, value: {field}, aggregate}`.
	 *
	 * @return float|null Null for an average, minimum or maximum when no object has a value.
	 *
	 * @throws InvalidArgumentException When the aggregate is not one of these.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	private function objectAggregate(ReportSectionSource $source, array $call): ?float {
		$values = $this->dates->values(span: new ReportValueSpan(source: $source, read: $call));
		return (new ReportValueAggregate())->of(metric: (string)($call['aggregate'] ?? ''), values: $values);
	}//end objectAggregate()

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

	/**
	 * A total, grouped or pivot section whose metric is SUMEXPR.
	 *
	 * @param array<string, mixed> $request `{source, section, filter}`: the source in its period, the section with its
	 *                                      `expression`, and the source filter narrowed to the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When SUMEXPR is not wired or the expression does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function section(array $request): array {
		if ($this->expressions === null) {
			throw new InvalidArgumentException('SUMEXPR is not available here');
		}

		return (new ReportExpressionSection(sums: $this->expressions))->data(request: $request);
	}//end section()

	/**
	 * The groups of a section over a status history.
	 *
	 * @param ReportSectionSpan    $span    Where the section counts (its source's status field) and over which period.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When no status history reader is wired or the section cannot be answered.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function statusHistory(ReportSectionSpan $span, array $section): array {
		if ($this->history === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->history->groups(span: $span, section: $section);
	}//end statusHistory()
}//end class
