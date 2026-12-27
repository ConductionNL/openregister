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
	 * @param ReportFieldProduct   $products Answers SUMPRODUCT.
	 * @param ReportNestedSums|null $nested  Sums the numbers nested items or entries carry; without it such a section is refused.
	 * @param ReportStatusHistory|null $history Answers a section over a status history; without it such a section is refused.
	 */
	public function __construct(
		private readonly ReportDateDifference $dates,
		private readonly ReportFieldProduct $products,
		private readonly ?ReportNestedSums $nested = null,
		private readonly ?ReportStatusHistory $history = null,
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

		return $this->dates->average(source: $source, filter: $call['filter'], dates: $call['args']);
	}//end answer()

	/**
	 * The summed groups of a grouped section over nested `items` or `entries`, as `[{key, value}]`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array{key: string, value: int|float}>
	 *
	 * @throws \InvalidArgumentException When no nested reader is wired or the section cannot be answered.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the property.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	public function nestedGroups(ReportSectionSource $source, array $section, array $filter): array {
		if ($this->nested === null) {
			throw new InvalidArgumentException('A section over `items` or `entries` is not available here');
		}

		return $this->nested->groups(source: $source, section: $section, filter: $filter);
	}//end nestedGroups()

	/**
	 * The groups of a section over a status history: transitions and the time spent before each.
	 *
	 * @param ReportSectionSource  $source  Where the section counts, with its status field.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When no status history reader is wired or the section cannot be answered.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function statusHistoryGroups(ReportSectionSource $source, array $section, array $filter): array {
		if ($this->history === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->history->groups(source: $source, section: $section, filter: $filter);
	}//end statusHistoryGroups()
}//end class
