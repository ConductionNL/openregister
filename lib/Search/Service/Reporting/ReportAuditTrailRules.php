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

use InvalidArgumentException;

/**
 * What one audit trail section may ask for: its metric, its recorded and column filters and, with a reference scope, the recorded paths it may read.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportAuditTrailRules {

	/**
	 * Constructor.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function __construct(
		private readonly ReportSectionRun $run,
	) {
	}//end __construct()

	/**
	 * The metric over a recorded number the section asks for, null when it counts.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the metric or a recorded path is not allowed.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function metric(): ?string {
		$metric = (new ReportRecordedMetric())->of(section: $this->run->section);
		$this->assertScopedPaths();
		if ($metric !== null && $this->run->type() === 'series') {
			throw new InvalidArgumentException('An audit trail metric MUST be on a total or grouped section');
		}

		return $metric;
	}//end metric()

	/**
	 * The source's filters on trail columns.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function columns(): array {
		return array_filter(
			$this->run->source->filter,
			fn (string $field): bool => $this->isRecorded(field: $field) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end columns()

	/**
	 * The source's filters on recorded fields, applied to each entry after the walk.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function recorded(): array {
		return array_diff_key($this->run->source->filter, $this->columns());
	}//end recorded()

	/**
	 * Whether a field names a recorded `changed.<path>`.
	 *
	 * @param string $field The field.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function isRecorded(string $field): bool {
		return (new ReportRecordedFields())->names(field: $field);
	}//end isRecorded()

	/**
	 * The group label of an entry's recorded value: a scalar as text, nothing as an empty key.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $field The recorded field.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function labelOf(array $entry, string $field): string {
		$value = (new ReportRecordedFields())->value(entry: $entry, field: $field);
		if (is_scalar($value) === false) {
			return '';
		}

		return $this->text(value: $value);
	}//end labelOf()

	/**
	 * A section with a reference scope reads only the recorded paths the scope allows.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section reads another recorded path.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function assertScopedPaths(): void {
		$reference = $this->run->source->reference;
		if ($reference === null) {
			return;
		}

		$used  = [(string)($this->run->section['groupBy'] ?? ''), (string)($this->run->section['field'] ?? '')];
		$named = array_merge(array_keys($this->recorded()), $used);
		$open  = array_merge([$reference['field']], ReportReferenceScope::ALLOWED_PATHS);
		foreach (array_filter($named, fn (string $path): bool => $this->isRecorded(field: $path)) as $path) {
			if (in_array($path, $open, true) === false) {
				throw new InvalidArgumentException(sprintf('A section with a reference scope can read only %s, not %s', implode(', ', $open), $path));
			}
		}
	}//end assertScopedPaths()

	/**
	 * A scalar as text: a boolean as `true` or `false`.
	 *
	 * @param bool|float|int|string $value The scalar.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function text(bool|float|int|string $value): string {
		if ($value === true || $value === false) {
			return var_export($value, true);
		}

		return (string)$value;
	}//end text()
}//end class
