<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Keeps the audit trail entries whose referenced object a reader may read.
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
 * Counts entries per group and, for a metric, keeps each group's recorded numbers for its figure.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportAuditTrailTally {

	/**
	 * Entries per group.
	 *
	 * @var array<string, int>
	 */
	private array $counts = [];

	/**
	 * The recorded numbers per group, when the section asks for a metric.
	 *
	 * @var array<string, array<int, float>>
	 */
	private array $numbers = [];

	/**
	 * The metric the section asks for, or null to count.
	 *
	 * @var string|null
	 */
	private readonly ?string $metric;

	/**
	 * Constructor.
	 *
	 * @param ReportSectionRun $run The section.
	 * @param callable         $key Names the group of an entry.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function __construct(
		private readonly ReportSectionRun $run,
		private $key,
	) {
		$this->metric = (new ReportRecordedMetric())->of(section: $run->section);
	}//end __construct()

	/**
	 * Count the entry unless it fails the filters on recorded fields.
	 *
	 * @param array<string, mixed> $entry   The entry.
	 * @param array<string, mixed> $filters The filters on recorded fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function addWhen(array $entry, array $filters): void {
		if ($filters === [] || (new ReportRecordedFields())->matches(entry: $entry, filters: $filters) === true) {
			$this->add(entry: $entry);
		}
	}//end addWhen()

	/**
	 * The count of each group, or its figure for a metric.
	 *
	 * @return array<string, int|float|null>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function result(): array {
		if ($this->metric === null) {
			return $this->counts;
		}

		$metric = $this->metric;

		return array_map(static fn (array $list): ?float => (new ReportRecordedMetric())->figure(metric: $metric, values: $list), $this->numbers);
	}//end result()

	/**
	 * Count one entry in its group and keep its number.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function add(array $entry): void {
		$group = ($this->key)($entry);
		$this->counts[$group] = (($this->counts[$group] ?? 0) + 1);
		$this->numbers[$group] ??= [];
		$number = $this->numberOf(entry: $entry);
		if ($number !== null) {
			$this->numbers[$group][] = $number;
		}
	}//end add()

	/**
	 * The number the entry recorded for the metric, null when it records none or the section counts.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function numberOf(array $entry): ?float {
		if ($this->metric === null) {
			return null;
		}

		return (new ReportRecordedMetric())->number(entry: $entry, field: (string)($this->run->section['field'] ?? ''));
	}//end numberOf()
}//end class
