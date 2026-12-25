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
 * The data source, its filter narrowed to the period, the render date and the field to group by.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportReadScope {

	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource  $source  The section's data source.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param DateTimeImmutable    $today   The render date.
	 * @param string|null          $groupBy The field to group by, or null for one group.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly array $filter,
		public readonly DateTimeImmutable $today,
		public readonly ?string $groupBy=null
	) {
	}//end __construct()

	/**
	 * The same scope, grouped by another field.
	 *
	 * @param string|null $groupBy The field to group by, or null for one group.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupedBy(?string $groupBy): self {
		return new self(source: $this->source, filter: $this->filter, today: $this->today, groupBy: $groupBy);
	}//end groupedBy()
}//end class
