<?php

/**
 * OpenRegister ReportSectionWidget
 *
 * The widget head of one report section: its title, key, type and data source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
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

/**
 * Builds the widget head every rendered section carries, so the writers and a
 * dashboard widget read the same title, key, type and data source. It lives
 * outside the generator to keep that class within its complexity bound.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionWidget {

	/**
	 * The widget head of a section. The subtitle is left empty for the caller, which knows the period.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportSectionSource  $source  Its register and schema.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function head(array $section, ReportSectionSource $source): array {
		return [
			'title' => (string)($section['title'] ?? $section['key'] ?? ''),
			'key' => (string)($section['key'] ?? ''),
			'subtitle' => '',
			'type' => (string)($section['type'] ?? 'grouped'),
			'dataSource' => ['mode' => 'aggregation', 'register' => $source->register, 'schema' => $source->schema],
		];
	}//end head()
}//end class
