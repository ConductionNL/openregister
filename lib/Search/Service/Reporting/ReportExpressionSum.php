<?php

/**
 * ReportExpressionSum — the SUMEXPR of a calculated report metric.
 *
 * The sum, over a section's objects, of a per-object expression such as
 * `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`.
 * The aggregation runner cannot compute a value per object, so the objects are
 * read with the caller's rights by `ReportRowReader` and the values summed here,
 * as ReportFieldProduct does for SUMPRODUCT. A field the caller may not read
 * refuses the metric; an object whose value is null adds nothing.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Sums a per-object expression over a section's objects with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportExpressionSum {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the section's objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
	) {
	}//end __construct()

	/**
	 * The sum of the expression over the section's objects; null when no object has a value.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, args: {expression}, period}`: the period filter, the
	 *                                     parsed ReportObjectExpression and the ReportPeriod (or null).
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a field.
	 * @throws \InvalidArgumentException When the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function sum(ReportSectionSource $source, array $call): ?float {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		$expression = $call['args']['expression'];
		$period     = ($call['period'] ?? null);
		$sum        = null;
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $call['filter'], fields: $expression->fields()) as $row) {
			$value = $expression->valueFor(row: $row, period: $period);
			if ($value !== null) {
				$sum = (($sum ?? 0.0) + $value);
			}
		}

		return $sum;
	}//end sum()
}//end class
