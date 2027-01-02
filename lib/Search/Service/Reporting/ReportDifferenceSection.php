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
		$count = ['difference' => new ReportDifference(declaration: $section['difference']), 'condition' => null];
		if (is_string($section['condition'] ?? null) === true) {
			$count['condition'] = new ReportCondition(condition: $section['condition']);
		}

		if ((string)($section['type'] ?? 'grouped') === 'metric') {
			return $this->metricData(section: $section, total: array_sum($this->missingCounts(scope: $scope->groupedBy(groupBy: null), count: $count)));
		}

		$groups = [];
		foreach ($this->missingCounts(scope: $scope->groupedBy(groupBy: (string)($section['groupBy'] ?? '')), count: $count) as $key => $missing) {
			$groups[] = ['key' => (string)$key, 'value' => $missing];
		}

		return ['groups' => (new ReportSectionRows())->countsShaped(groups: $groups, section: $section)];
	}//end data()

	/**
	 * A metric section's data: its total as one group and as the metric block.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int                  $total   The missing members.
	 *
	 * @return array<string, mixed> The section data.
	 */
	private function metricData(array $section, int $total): array {
		$title = (string)($section['title'] ?? $section['key'] ?? 'Metric');

		return [
			'groups' => [['key' => $title, 'value' => $total]],
			'metric' => (new ReportSectionRows())->metricBlock(section: $section, value: $total, decimals: 0),
		];
	}//end metricData()

	/**
	 * Per group key, the members of `from` that no readable object of `subtract` matches on the key fields.
	 *
	 * @param ReportReadScope                                                      $scope The read of `from`, grouped or not.
	 * @param array{difference: ReportDifference, condition: ReportCondition|null} $count The sources and key fields, and the
	 *                                                                                    condition a `from` object meets (null: any).
	 *
	 * @return array<string, int> The missing members per group key; a group with none is left out.
	 *
	 * @throws InvalidArgumentException When rows cannot be read here.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function missingCounts(ReportReadScope $scope, array $count): array {
		$difference = $count['difference'];
		$isMissing  = $this->missingTest(scope: $scope, difference: $difference);
		$counts     = [];
		$rows       = $this->counts()->matchingRows(scope: $scope, read: ['fields' => $difference->fromFields(), 'condition' => $count['condition']]);
		foreach ($rows as $group => $row) {
			$missing = count(array_filter($difference->memberKeys(row: $row), $isMissing));
			if ($missing > 0) {
				$counts[$group] = (($counts[$group] ?? 0) + $missing);
			}
		}

		return $counts;
	}//end missingCounts()

	/**
	 * A test that tells whether a member key has no readable object of `subtract`.
	 *
	 * @param ReportReadScope  $scope      The read of `from`, for its register when `subtract` names none.
	 * @param ReportDifference $difference The sources and key fields.
	 *
	 * @return callable(string|null): bool True for a member key no object covers; null keys always.
	 *
	 * @throws InvalidArgumentException When rows cannot be read here.
	 */
	private function missingTest(ReportReadScope $scope, ReportDifference $difference): callable {
		$source = $difference->subtractSource();
		if ($source['register'] === '') {
			$source['register'] = $scope->source->register;
		}

		$present = [];
		foreach ($this->counts()->readableRows(source: $source, fields: $difference->subtractFields()) as $row) {
			$present += array_fill_keys($difference->subtractKeys(row: $row), true);
		}

		return static fn (?string $key): bool => $key === null || isset($present[$key]) === false;
	}//end missingTest()

	/**
	 * The rights-checked row reads.
	 *
	 * @return ReportConditionCount The reads.
	 *
	 * @throws InvalidArgumentException When this section was built only to check its configuration.
	 */
	private function counts(): ReportConditionCount {
		if ($this->counts === null) {
			throw new InvalidArgumentException('A difference section is not available here');
		}

		return $this->counts;
	}//end counts()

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
		if (in_array(needle: (string)($section['type'] ?? 'grouped'), haystack: ['metric', 'grouped'], strict: true) === false) {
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
