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
 * A key wins over a position. A section compared with earlier periods appears
 * once per period under the same key, and each comparison block says which
 * comparison it is. Without a period the block of the requested period is
 * picked; with one, the block of that comparison.
 *
 * @spec openspec/changes/report-section-comparison-period/specs/rapportage-bi-export/spec.md#requirement-a-widget-reads-a-report-section-of-a-chosen-comparison-period
 */
final class ReportJsonSection {
	/**
	 * Constructor.
	 *
	 * @param string $period A comparison (`previous-period`, `previous-year`, `earlier-year`), or '' for the requested period.
	 */
	public function __construct(
		private readonly string $period='',
	) {
	}//end __construct()

	/**
	 * The section the widget asked for, or null when the report has none by that name and period.
	 *
	 * @param array<string, mixed> $document The json report.
	 * @param string               $wanted   A section key, or its position counted from 0.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/report-section-comparison-period/specs/rapportage-bi-export/spec.md#requirement-a-widget-reads-a-report-section-of-a-chosen-comparison-period
	 */
	public function pick(array $document, string $wanted): ?array {
		$sections = array_values(array_filter((array)($document['sections'] ?? []), 'is_array'));
		$keyed    = array_values(
			array_filter($sections, static fn (array $section): bool => ($section['key'] ?? '') === $wanted)
		);
		if ($keyed !== []) {
			return $this->block(blocks: $keyed);
		}

		if (ctype_digit($wanted) === false || $this->period !== '') {
			return null;
		}

		return ($sections[(int)$wanted] ?? null);
	}//end pick()

	/**
	 * The block of one section for the period: its comparison block, or the first
	 * block that is no comparison (else the first block, for a document without marks).
	 *
	 * @param array<int, array<string, mixed>> $blocks The section's blocks, in document order.
	 *
	 * @return array<string, mixed>|null
	 */
	private function block(array $blocks): ?array {
		foreach ($blocks as $block) {
			if ((string)($block['comparison'] ?? '') === $this->period) {
				return $block;
			}
		}

		if ($this->period !== '') {
			return null;
		}

		return $blocks[0];
	}//end block()
}//end class
