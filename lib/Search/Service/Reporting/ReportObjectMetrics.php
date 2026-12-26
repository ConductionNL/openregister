<?php

/**
 * ReportObjectMetrics — the calculated-metric calls answered per object.
 *
 * DATEDIFF and SUMPRODUCT cannot be answered by the aggregation runner, which
 * gives one number per column: both read the section's objects with the
 * caller's rights and work per object. This bundle hands each call to its
 * reader, so a section query needs one collaborator for both.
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
 * Answers DATEDIFF and SUMPRODUCT through their per-object readers.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportObjectMetrics {
	/**
	 * Constructor.
	 *
	 * @param ReportDateDifference $dates    Answers DATEDIFF.
	 * @param ReportFieldProduct   $products    Answers SUMPRODUCT.
	 * @param ReportExpressionSum|null $expressions Answers SUMEXPR; without it SUMEXPR is refused.
	 */
	public function __construct(
		private readonly ReportDateDifference $dates,
		private readonly ReportFieldProduct $products,
		private readonly ?ReportExpressionSum $expressions = null,
	) {
	}//end __construct()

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
		if ($call['metric'] === ReportMetricExpression::SUMEXPR) {
			if ($this->expressions === null) {
				throw new InvalidArgumentException('SUMEXPR is not available here');
			}

			return $this->expressions->sum(source: $source, call: $call);
		}

		if ($call['metric'] === ReportMetricExpression::SUMPRODUCT) {
			return $this->products->sum(source: $source, call: $call);
		}

		return $this->dates->average(source: $source, filter: $call['filter'], dates: $call['args']);
	}//end answer()

	/**
	 * A total, grouped or pivot section whose metric is SUMEXPR.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, with its `expression`.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param ReportPeriod|null    $period  The period, for MONTHS_IN_PERIOD.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When SUMEXPR is not wired or the expression does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function section(ReportSectionSource $source, array $section, array $filter, ?ReportPeriod $period): array {
		if ($this->expressions === null) {
			throw new InvalidArgumentException('SUMEXPR is not available here');
		}

		return (new ReportExpressionSection(sums: $this->expressions))->data(source: $source, section: $section, filter: $filter, period: $period);
	}//end section()
}//end class
