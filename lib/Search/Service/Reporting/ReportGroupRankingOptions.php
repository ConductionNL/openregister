<?php

/**
 * The checks on a report section's ordering options.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * What is wrong with a grouped section's `orderBy`, `direction`, `limit` and
 * `other`, for ReportGroupRanking::assertSection(); the two small
 * checks it shares with ReportGroupRanking (a label, an averaging section)
 * are repeated here rather than called statically.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupRankingOptions {

	/**
	 * The ordering options with a fixed set of values, and those values.
	 *
	 * @var array<string, list<string>>
	 */
	private const CHOICES = ['orderBy' => ReportGroupRanking::ORDER_FIELDS, 'direction' => ReportGroupRanking::DIRECTIONS];

	/**
	 * What is wrong with the ordering options, or null when nothing is.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function problem(array $section): ?string {
		return (self::choiceProblem(section: $section) ?? self::limitProblem(section: $section) ?? self::otherProblem(section: $section));
	}//end problem()

	/**
	 * What is wrong with `orderBy` or `direction`, or null.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function choiceProblem(array $section): ?string {
		foreach (self::CHOICES as $option => $allowed) {
			if (self::choiceIsAllowed(option: $option, value: ($section[$option] ?? null)) === false) {
				return sprintf('`%s` MUST be one of: %s', $option, implode(', ', $allowed));
			}
		}

		return null;
	}//end choiceProblem()

	/**
	 * Whether one ordering option holds an allowed value. An absent option is
	 * allowed, and so is an `orderBy` list, which is checked elsewhere.
	 *
	 * @param string $option The option name, a key of CHOICES.
	 * @param mixed  $value  The option's value in the section.
	 *
	 * @return bool
	 */
	private static function choiceIsAllowed(string $option, mixed $value): bool {
		if ($value === null || ($option === 'orderBy' && is_array($value) === true)) {
			return true;
		}

		return in_array(needle: $value, haystack: self::CHOICES[$option], strict: true);
	}//end choiceIsAllowed()

	/**
	 * What is wrong with `limit`, or null.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function limitProblem(array $section): ?string {
		if (self::isValidLimit(limit: ($section['limit'] ?? null)) === false) {
			return '`limit` MUST be a whole number of 1 or more';
		}

		return null;
	}//end limitProblem()

	/**
	 * Whether `limit` is absent or a whole number of 1 or more.
	 *
	 * @param mixed $limit The section's `limit`.
	 *
	 * @return bool
	 */
	private static function isValidLimit(mixed $limit): bool {
		return $limit === null || (is_int($limit) === true && $limit >= 1);
	}//end isValidLimit()

	/**
	 * What is wrong with `other`, or null: it is a label or false, and an average has no rest row.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function otherProblem(array $section): ?string {
		$other = ($section['other'] ?? false);
		if ($other === false) {
			return null;
		}

		if (self::isLabel(value: $other) === false) {
			return '`other` MUST be a label or false';
		}

		if (self::averages(section: $section) === true) {
			return '`other` cannot combine averages; set it to false';
		}

		return null;
	}//end otherProblem()

	/**
	 * Whether a value can label the rest row: text that is not blank.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isLabel(mixed $value): bool {
		return (is_string($value) === true && trim($value) !== '');
	}//end isLabel()

	/**
	 * Whether the section averages.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 */
	private static function averages(array $section): bool {
		return (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT) === AggregationQuery::METRIC_AVG;
	}//end averages()
}//end class
