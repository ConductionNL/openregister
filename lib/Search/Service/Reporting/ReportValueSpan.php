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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * A value object: the per-object values of one section, a percentile or a histogram.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */
final class ReportValueSpan {
	/**
	 * The section filter, narrowed to the period.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $filter;

	/**
	 * `{field}` or `{dates: {later, earlier, unit}}`; a section qualifies.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $value;

	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, value}`: the narrowed filter, and the field or dates to read.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		array $read,
	) {
		$this->filter = (array)($read['filter'] ?? []);
		$this->value = (array)($read['value'] ?? []);
	}//end __construct()

	/**
	 * The same source and filter, reading another field or dates.
	 *
	 * @param array<string, mixed> $value `{field}` or `{dates}`.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function reading(array $value): self {
		return new self(source: $this->source, read: ['filter' => $this->filter, 'value' => $value]);
	}//end reading()

	/**
	 * The numeric field, or null when the span reads dates.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function names(): bool {
		return $this->field() !== null || ($this->later() !== '' && $this->earlier() !== '');
	}//end names()

	/**
	 * The later date field, `TODAY` for the run's moment; empty when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function later(): string {
		return $this->date(key: 'later');
	}//end later()

	/**
	 * The earlier date field; empty when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function earlier(): string {
		return $this->date(key: 'earlier');
	}//end earlier()

	/**
	 * The DATEDIFF unit, `days` when none is named.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
	 */
	public function unit(): string {
		$unit = $this->date(key: 'unit');
		if ($unit === '') {
			return 'days';
		}

		return $unit;
	}//end unit()

	/**
	 * Whether the dates are counted in working days, through a calendar, rather than in a unit of time.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function inWorkdays(): bool {
		return ($this->unit() === ReportMetricExpression::WORKDAYS);
	}//end inWorkdays()

	/**
	 * Seconds in the dates' unit, which one date difference is divided by.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function seconds(): float {
		$unit = $this->unit();
		return (float)(ReportMetricExpression::DATEDIFF_UNITS[$unit] ?? throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$unit.'"'));
	}//end seconds()

	/**
	 * The properties the read guard checks: the field, or both dates but `TODAY`.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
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
