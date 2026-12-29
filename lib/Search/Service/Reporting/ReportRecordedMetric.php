<?php

/**
 * The figure an audit trail section computes over a number its entries recorded.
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
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Sum, mean, median and percentiles over recorded numbers. An entry without the
 * number is left out of the figure, so a missing value never counts as zero.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportRecordedMetric {

	/**
	 * The metric names besides MEDIAN and P1 to P99.
	 */
	private const PLAIN = ['sum', 'avg'];

	/**
	 * The metric a section asks for, normalised, or null when it only counts.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null `sum`, `avg`, `MEDIAN` or `P<n>`; null for a count.
	 *
	 * @throws InvalidArgumentException When the metric is unknown or its field is not a recorded field.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function of(array $section): ?string {
		$metric = (string)($section['metric'] ?? 'count');
		if ($metric === 'count') {
			return null;
		}

		$name = $this->name(metric: $metric);
		if ((new ReportRecordedFields())->names(field: (string)($section['field'] ?? '')) === false) {
			throw new InvalidArgumentException('An audit trail metric MUST name its number as a recorded field changed.<path> in `field`');
		}

		return $name;
	}//end of()

	/**
	 * The figure over the values, or null when there are none.
	 *
	 * @param string            $metric The normalised metric.
	 * @param array<int, float> $values The recorded numbers.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function figure(string $metric, array $values): ?float {
		if ($values === []) {
			return null;
		}

		if ($metric === 'sum') {
			return (float)array_sum($values);
		}

		if ($metric === 'avg') {
			return (float)array_sum($values) / (float)count($values);
		}

		return $this->percentileOf(metric: $metric, values: $values);
	}//end figure()

	/**
	 * The percentile a MEDIAN or P<n> metric names, over the numbers.
	 *
	 * @param string            $metric The metric name.
	 * @param array<int, float> $values The numbers.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function percentileOf(string $metric, array $values): ?float {
		$distribution = new ReportDistribution();

		return $distribution->percentile(values: $values, rank: (float)$distribution->rankOf(name: $metric));
	}//end percentileOf()

	/**
	 * The number an entry recorded under the field, or null when it is not a number.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $field The recorded field.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function number(array $entry, string $field): ?float {
		$value = (new ReportRecordedFields())->value(entry: $entry, field: $field);
		if (is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end number()

	/**
	 * The normalised metric name.
	 *
	 * @param string $metric The metric as the template writes it.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the metric is unknown.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function name(string $metric): string {
		if (in_array(strtolower($metric), self::PLAIN, true) === true) {
			return strtolower($metric);
		}

		if ((new ReportDistribution())->rankOf(name: $metric) !== null) {
			return strtoupper($metric);
		}

		throw new InvalidArgumentException('An audit trail metric MUST be count, sum, avg, MEDIAN or P1 to P99');
	}//end name()
}//end class
