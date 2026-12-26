<?php

/**
 * What a per-object value of a report reads: the source, its filter, and
 * either a numeric `field` or `dates` (`{later, earlier, unit}`).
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
 * A value object: the per-object values of one section, a percentile or a histogram.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportValueSpan {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $filter The section filter, narrowed to the period.
	 * @param array<string, mixed> $value  `{field}` or `{dates: {later, earlier, unit}}`; a section qualifies.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly array $filter,
		private readonly array $value,
	) {
	}//end __construct()

	/**
	 * The numeric field, or null when the span reads dates.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function field(): ?string {
		$field = ($this->value['field'] ?? null);
		if (is_string($field) === false) {
			return null;
		}

		return $field;
	}//end field()

	/**
	 * Whether the span names a field, or two dates.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function names(): bool {
		return $this->field() !== null || ($this->later() !== '' && $this->earlier() !== '');
	}//end names()

	/**
	 * The later date field, `TODAY` for the run's moment; empty when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function later(): string {
		return $this->date(key: 'later');
	}//end later()

	/**
	 * The earlier date field; empty when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function earlier(): string {
		return $this->date(key: 'earlier');
	}//end earlier()

	/**
	 * The DATEDIFF unit, `days` when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function unit(): string {
		$unit = $this->date(key: 'unit');
		if ($unit === '') {
			return 'days';
		}

		return $unit;
	}//end unit()

	/**
	 * The properties the read guard checks: the field, or both dates but `TODAY`.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function readFields(): array {
		$field = $this->field();
		if ($field !== null) {
			return [$field];
		}

		return array_values(array_diff([$this->later(), $this->earlier()], [ReportDateDifference::TODAY]));
	}//end readFields()

	/**
	 * One key of `dates` as text; empty when it is missing.
	 *
	 * @param string $key The key.
	 *
	 * @return string
	 */
	private function date(string $key): string {
		$dates = ($this->value['dates'] ?? []);
		if (is_array($dates) === false || is_string($dates[$key] ?? null) === false) {
			return '';
		}

		return $dates[$key];
	}//end date()
}//end class
