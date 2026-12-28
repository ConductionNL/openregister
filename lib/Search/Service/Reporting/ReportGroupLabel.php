<?php

/**
 * The label a report writer shows for one group.
 *
 * A group is named by its `label` (a vocabulary label) before its `key`. A
 * bucket a series forecast projected reads `<label> (forecast)`, so every
 * writer marks it the same way.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Names a group in a rendered report.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupLabel {
	/**
	 * A group's label as the report shows it: a projected bucket reads `<label> (forecast)`.
	 *
	 * @param array<string, mixed> $group One group.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function of(array $group): string {
		$label = (string)($group['label'] ?? $group['key'] ?? '');
		if (($group['forecast'] ?? false) === true) {
			return $label . ' (forecast)';
		}

		return $label;
	}//end of()
}//end class
