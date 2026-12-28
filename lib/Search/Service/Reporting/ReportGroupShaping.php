<?php

/**
 * What a grouped section's counted groups become: rolled up along a tree, or with their vocabulary rows.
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
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Shapes a section's counted data for ReportTemplateGenerator: a section with
 * `rollUp` is rolled up along its tree, any other gets its vocabulary rows.
 *
 * Vocabulary rows would add rows without a level to a tree that is already
 * complete, so a roll-up skips them.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */
class ReportGroupShaping {

	/**
	 * Wire the shaping.
	 *
	 * @param ReportVocabularyRows|null $vocabulary Lists every value of a grouped section's vocabulary, labelled; without it `vocabulary` is not read.
	 * @param ReportRollUpSection|null  $rollUps    Rolls a grouped section up along its tree; without it a `rollUp` section is refused.
	 */
	public function __construct(
		private readonly ?ReportVocabularyRows $vocabulary=null,
		private readonly ?ReportRollUpSection $rollUps=null,
	) {
	}//end __construct()

	/**
	 * A section's data rolled up along its tree when it declares `rollUp`, else with its vocabulary rows.
	 *
	 * @param array<string, mixed> $shape `source` (where the section counts), `section` and `data` (as counted).
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @throws InvalidArgumentException When the section rolls up and no roll-up reader is wired.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRollUpSection::config() is a stateless check of the section.
	 */
	public function apply(array $shape): array {
		['source' => $source, 'section' => $section, 'data' => $data] = $shape;
		$rollUp = ReportRollUpSection::config(section: $section);
		if ($rollUp !== null) {
			$data['groups'] = $this->rolledUp(request: ['source' => $source, 'rollUp' => $rollUp, 'groups' => ($data['groups'] ?? [])]);
			return $data;
		}

		if ($this->vocabulary !== null) {
			return $this->vocabulary->apply(source: $source, section: $section, data: $data);
		}

		return $data;
	}//end apply()

	/**
	 * A grouped section's groups rolled up along its tree.
	 *
	 * @param array<string, mixed> $request `source`, `rollUp` and `groups` of the section.
	 *
	 * @return list<array{key: string, label: string, level: int, value: float}> The roll-up rows.
	 *
	 * @throws InvalidArgumentException When no roll-up reader is wired.
	 */
	private function rolledUp(array $request): array {
		if ($this->rollUps === null) {
			throw new InvalidArgumentException('This report engine cannot roll a section up along a tree');
		}

		return $this->rollUps->rows(request: $request);
	}//end rolledUp()
}//end class
