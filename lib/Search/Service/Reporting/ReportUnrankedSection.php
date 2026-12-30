<?php

/**
 * A grouped section that cannot be ordered or cut.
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
 * @spec openspec/changes/report-grouped-ranking-paths/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * A pivot (`columnBy`) or metric-list (`metrics`) section answers with a
 * table rather than one figure per group, so there is no single figure to
 * rank its rows by: an ordering option on it is refused (ReportGroupRanking).
 *
 * @spec openspec/changes/report-grouped-ranking-paths/specs/rapportage-bi-export/spec.md
 */
final class ReportUnrankedSection {
	/**
	 * The first ordering option such a section names, as a problem; null when it names none or can be ranked.
	 *
	 * `other: false` asks for nothing and passes.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/report-grouped-ranking-paths/specs/rapportage-bi-export/spec.md
	 */
	public static function problem(array $section): ?string {
		$kind = self::kindOf(section: $section);
		$option = self::namedOption(section: $section);
		if ($kind === null || $option === null) {
			return null;
		}

		return sprintf('`%s` cannot order or cut %s; leave it out', $option, $kind);
	}//end problem()

	/**
	 * The first ordering option the section names; `other: false` asks for nothing and does not count.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function namedOption(array $section): ?string {
		foreach (ReportGroupRanking::OPTIONS as $option) {
			if (($section[$option] ?? false) !== false) {
				return $option;
			}
		}

		return null;
	}//end namedOption()

	/**
	 * What kind of unrankable section this is, for the message; null when it can be ranked.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function kindOf(array $section): ?string {
		if (is_string($section['columnBy'] ?? null) === true) {
			return 'a pivot section (`columnBy`)';
		}

		if (isset($section['metrics']) === true) {
			return 'a section with a metric list (`metrics`)';
		}

		return null;
	}//end kindOf()
}//end class
