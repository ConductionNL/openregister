<?php

/**
 * ReportFieldProduct — the SUMPRODUCT of a calculated report metric.
 *
 * The sum, over a section's objects, of one number field times another:
 * `SUMPRODUCT(position, impressions) / SUM(impressions)` is the
 * impressions-weighted mean position. The aggregation runner answers one
 * number per column and cannot multiply two columns per object, so the
 * objects are read with the caller's rights by `ReportRowReader` and the
 * products are summed here. A property the caller may not read refuses the
 * metric, as an aggregation over it is refused; an object missing either
 * number adds nothing.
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
 * Sums a per-object product of two number fields with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportFieldProduct {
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
	 * The sum of `first * second` over the section's objects; null when no object has both.
	 *
	 * @param ReportSectionSource         $source  Where the section counts.
	 * @param array<string, mixed>        $filter  The section filter, narrowed to the period.
	 * @param array{0: string, 1: string} $factors The two number fields.
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a property.
	 * @throws \InvalidArgumentException When the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function sum(ReportSectionSource $source, array $filter, array $factors): ?float {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		$sum = null;
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: [$factors[0], $factors[1]]) as $row) {
			$product = self::product(row: $row, first: $factors[0], second: $factors[1]);
			if ($product !== null) {
				$sum = (($sum ?? 0.0) + $product);
			}
		}

		return $sum;
	}//end sum()

	/**
	 * The product of two number fields on one object, or null when either is missing or not a number.
	 *
	 * @param array<string, mixed> $row    The rendered object.
	 * @param string               $first  The first field.
	 * @param string               $second The second field.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function product(array $row, string $first, string $second): ?float {
		$left = ReportRowFields::valueOf(row: $row, field: $first);
		$right = ReportRowFields::valueOf(row: $row, field: $second);
		if (is_numeric($left) === false || is_numeric($right) === false) {
			return null;
		}

		return ((float) $left * (float) $right);
	}//end product()
}//end class
