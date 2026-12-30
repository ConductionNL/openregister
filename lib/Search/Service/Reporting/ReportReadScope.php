<?php

/**
 * OpenRegister ReportReadScope
 *
 * Where and when a conditions, classify or rows section reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;

/**
 * The data source, its filter narrowed to the period with the render date, and the field to group by.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportReadScope {

	/**
	 * The field to group by, or null for one group.
	 *
	 * @var string|null
	 */
	private ?string $groupBy = null;

	/**
	 * The sections rendered so far, by key, for a section limited `within` one of them.
	 *
	 * @var array<string, array{within: int, groups: int}>
	 */
	private array $sets = [];

	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource $source The section's data source.
	 * @param ReportReadWindow    $window The period and the render date.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly ReportReadWindow $window
	) {
	}//end __construct()

	/**
	 * The same scope, grouped by a field.
	 *
	 * @param string|null $groupBy The field to group by, or null for one group.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupedBy(?string $groupBy): self {
		$scope = clone $this;
		$scope->groupBy = $groupBy;
		return $scope;
	}//end groupedBy()

	/**
	 * The same scope, knowing the sections rendered so far.
	 *
	 * @param array<string, array{within: int, groups: int}> $sets The sections rendered so far, by key.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function withSets(array $sets): self {
		$scope = clone $this;
		$scope->sets = $sets;
		return $scope;
	}//end withSets()

	/**
	 * The sections rendered so far, by key.
	 *
	 * @return array<string, array{within: int, groups: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function sets(): array {
		return $this->sets;
	}//end sets()

	/**
	 * The field to group by, or null for one group.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupBy(): ?string {
		return $this->groupBy;
	}//end groupBy()

	/**
	 * The source filter, narrowed to the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function filter(): array {
		return $this->window->period->narrow(filter: $this->source->filter, field: $this->source->dateField, cumulative: $this->source->cumulative);
	}//end filter()

	/**
	 * The period the report covers.
	 *
	 * @return ReportPeriod
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function period(): ReportPeriod {
		return $this->window->period;
	}//end period()

	/**
	 * The render date.
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function today(): DateTimeImmutable {
		return $this->window->today;
	}//end today()
}//end class
