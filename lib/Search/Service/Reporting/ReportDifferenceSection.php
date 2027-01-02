<?php

/**
 * OpenRegister ReportDifferenceSection
 *
 * A metric or grouped section with a `difference`: the members of one source that another lacks.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Counts, per group or in total, the members of `from` that no readable object of `subtract` matches.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */
final class ReportDifferenceSection {

	/**
	 * Constructor.
	 *
	 * @param ReportConditionCount|null $counts The rights-checked row reads; null where only the configuration is checked.
	 */
	public function __construct(
		private readonly ?ReportConditionCount $counts,
	) {
	}//end __construct()

	/**
	 * The section data: groups of missing counts, or a metric with the total.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   The read of `from`.
	 *
	 * @return array<string, mixed> The section data.
	 *
	 * @throws InvalidArgumentException When rows cannot be read here.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function data(array $section, ReportReadScope $scope): array {
		$difference = new ReportDifference(declaration: $section['difference']);
		$condition  = null;
		if (is_string($section['condition'] ?? null) === true) {
			$condition = new ReportCondition(condition: $section['condition']);
		}

		$rows = new ReportSectionRows();
		if ((string)($section['type'] ?? 'grouped') === 'metric') {
			$total = array_sum($this->missingCounts(scope: $scope->groupedBy(groupBy: null), difference: $difference, condition: $condition));
			$title = (string)($section['title'] ?? $section['key'] ?? 'Metric');

			return ['groups' => [['key' => $title, 'value' => $total]], 'metric' => $rows->metricBlock(section: $section, value: $total, decimals: 0)];
		}

		$grouped = $scope->groupedBy(groupBy: (string)($section['groupBy'] ?? ''));
		$groups  = [];
		foreach ($this->missingCounts(scope: $grouped, difference: $difference, condition: $condition) as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return ['groups' => $rows->countsShaped(groups: $groups, section: $section)];
	}//end data()

	/**
	 * Per group key, the members of `from` that no readable object of `subtract` matches on the key fields.
	 *
	 * @param ReportReadScope      $scope      The read of `from`, grouped or not.
	 * @param ReportDifference     $difference The sources and key fields.
	 * @param ReportCondition|null $condition  The condition a `from` object must meet, or null.
	 *
	 * @return array<string, int> The missing members per group key; a group with none is left out.
	 *
	 * @throws InvalidArgumentException When rows cannot be read here.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function missingCounts(ReportReadScope $scope, ReportDifference $difference, ?ReportCondition $condition): array {
		if ($this->counts === null) {
			throw new InvalidArgumentException('A difference section is not available here');
		}

		$present = [];
		foreach ($this->counts->readableRows(scope: $scope, source: $difference->subtractSource(), fields: $difference->subtractFields()) as $row) {
			foreach ($difference->subtractKeys(row: $row) as $key) {
				$present[$key] = true;
			}
		}

		$counts = [];
		foreach ($this->counts->matchingRows(scope: $scope, fields: $difference->fromFields(), condition: $condition) as $group => $row) {
			$missing = array_filter(
				$difference->memberKeys(row: $row),
				static fn (?string $key): bool => $key === null || isset($present[$key]) === false
			);
			if ($missing !== []) {
				$counts[$group] = (($counts[$group] ?? 0) + count($missing));
			}
		}

		return $counts;
	}//end missingCounts()

	/**
	 * Refuse a malformed `difference`, or one on a section that does not count members.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the option cannot be used, naming the section.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function assertConfig(array $section): void {
		$name = (string)($section['key'] ?? '');
		$type = (string)($section['type'] ?? 'grouped');
		if ($type !== 'metric' && $type !== 'grouped') {
			throw new InvalidArgumentException(sprintf('Section "%s": difference needs a metric or grouped section', $name));
		}

		if (($section['metric'] ?? 'count') !== 'count' || ($section['conditionalShare'] ?? false) === true) {
			throw new InvalidArgumentException(sprintf('Section "%s": difference counts members, so it takes no metric or conditionalShare', $name));
		}

		try {
			new ReportDifference(declaration: $section['difference']);
		} catch (InvalidArgumentException $error) {
			throw new InvalidArgumentException(sprintf('Section "%s": %s', $name, $error->getMessage()), 0, $error);
		}
	}//end assertConfig()
}//end class
