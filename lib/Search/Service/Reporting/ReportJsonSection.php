<?php

/**
 * OpenRegister ReportJsonSection
 *
 * Picks one section out of a json report, for a widget that shows one section.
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
 * One section of a json report, named by its key or by its position.
 *
 * A key wins over a position. A section compared with the previous year appears
 * twice under the same key; the first one, the requested period, is picked.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportJsonSection {
	/**
	 * The section the widget asked for, or null when the report has none by that name.
	 *
	 * @param array<string, mixed> $document The json report.
	 * @param string               $wanted   A section key, or its position counted from 0.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function pick(array $document, string $wanted): ?array {
		$sections = array_values(array_filter((array)($document['sections'] ?? []), 'is_array'));
		foreach ($sections as $section) {
			if (($section['key'] ?? '') === $wanted) {
				return $section;
			}
		}

		if (ctype_digit($wanted) === true) {
			return ($sections[(int)$wanted] ?? null);
		}

		return null;
	}//end pick()
}//end class
