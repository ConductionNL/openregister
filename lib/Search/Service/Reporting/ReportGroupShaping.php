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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Shapes a section's counted data for ReportTemplateGenerator: a section with
 * `rollUp` is rolled up along its tree, any other gets its vocabulary rows,
 * and a section that counts an object under several values gets a note.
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
	 * @param ReportGroupedExtras $grouped The optional roll-up reader, vocabulary rows and multi-value check.
	 */
	public function __construct(
		private readonly ReportGroupedExtras $grouped=new ReportGroupedExtras(),
	) {
	}//end __construct()

	/**
	 * A section's data rolled up along its tree when it declares `rollUp`, else with its vocabulary rows,
	 * and with the multi-value note when it counts an object under several values.
	 *
	 * @param array<string, mixed> $shape `source` (where the section counts), `section` and `data` (as counted).
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @throws InvalidArgumentException When the section rolls up and no roll-up reader is wired.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 */
	public function apply(array $shape): array {
		$data = $this->shapedGroups(shape: $shape);
		$multiValue = $this->grouped->multiValue;
		if ($multiValue !== null && $multiValue->applies(source: $shape['source'], section: $shape['section']) === true) {
			$data['note'] = ReportMultiValueGroups::NOTE;
		}

		return $data;
	}//end apply()

	/**
	 * The groups rolled up when the section declares `rollUp`, else with its vocabulary rows.
	 *
	 * @param array<string, mixed> $shape `source`, `section` and `data` (as counted).
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRollUpSection::config() is a stateless check of the section.
	 */
	private function shapedGroups(array $shape): array {
		['source' => $source, 'section' => $section, 'data' => $data] = $shape;
		$rollUp = ReportRollUpSection::config(section: $section);
		if ($rollUp !== null) {
			$data['groups'] = $this->rolledUp(request: ['source' => $source, 'rollUp' => $rollUp, 'groups' => ($data['groups'] ?? [])]);
			return $data;
		}

		return $this->withVocabularyRows(shape: $shape);
	}//end shapedGroups()

	/**
	 * The data with the section's vocabulary rows, then ordered and cut when it was counted without its options.
	 *
	 * @param array<string, mixed> $shape `source`, `section` and `data` (as counted).
	 *
	 * @return array<string, mixed> The data.
	 */
	private function withVocabularyRows(array $shape): array {
		['source' => $source, 'section' => $section, 'data' => $data] = $shape;
		$vocabulary = $this->grouped->vocabulary;
		if ($vocabulary === null) {
			return $data;
		}

		$data = $vocabulary->apply(source: $source, section: $section, data: $data);
		if ($this->labelsVocabulary(section: $section) === true && is_array($data['groups'] ?? null) === true && isset($data['pivot']) === false) {
			// Counted without its ordering options (countedSection()), so the vocabulary's own rows are ranked too.
			$data['groups'] = (new ReportSectionRows())->ranked(groups: $data['groups'], section: self::rankedAs(section: $section));
		}

		return $data;
	}//end withVocabularyRows()

	/**
	 * The section as its groups are ranked: a `currentValue` section always counts, so its rest row sums whatever metric it names.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed>
	 */
	private static function rankedAs(array $section): array {
		if (isset($section['currentValue']) === false) {
			return $section;
		}

		return ['metric' => AggregationQuery::METRIC_COUNT] + $section;
	}//end rankedAs()

	/**
	 * The section as it is to be counted: without its ordering options when its vocabulary rows are added afterwards.
	 *
	 * Ranking before the vocabulary rows are in would let them back in as 0 after the cut, so such a
	 * section is ordered and cut here, after labelling (shapedGroups()).
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed> The section to count.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function countedSection(array $section): array {
		if ($this->labelsVocabulary(section: $section) === false) {
			return $section;
		}

		return array_diff_key($section, array_flip(ReportGroupRanking::OPTIONS));
	}//end countedSection()

	/**
	 * Whether this shaping adds the section's vocabulary rows: a reader is wired, the section names a vocabulary and does not roll up.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRollUpSection::config() and ReportVocabularyRows::names() are stateless checks of the section.
	 */
	private function labelsVocabulary(array $section): bool {
		return $this->grouped->vocabulary !== null
			&& ReportRollUpSection::config(section: $section) === null
			&& ReportVocabularyRows::names(section: $section) === true;
	}//end labelsVocabulary()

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
		$rollUps = $this->grouped->rollUps;
		if ($rollUps === null) {
			throw new InvalidArgumentException('This report engine cannot roll a section up along a tree');
		}

		return $rollUps->rows(request: $request);
	}//end rolledUp()
}//end class
