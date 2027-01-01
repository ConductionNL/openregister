<?php

/**
 * Orders the groups of a grouped report section and cuts them after N.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section's `orderBy` (`value` or `key`), `direction` (`asc` or
 * `desc`), `limit` and `other`: the groups sorted, the first `limit` kept and
 * the rest combined into one row labelled `other` (default `other`; `false`
 * leaves the rest out). Equal values keep a stable order by key. A group
 * without a number sorts last whatever the direction.
 *
 * The rest row sums counts and sums, takes the smallest minimum and the
 * largest maximum. Averages cannot be combined without their group sizes,
 * so an averaging section has no rest row and refuses a named one.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupRanking {

	/**
	 * What a section may order by: the group's figure or its key.
	 *
	 * @var list<string>
	 */
	public const ORDER_FIELDS = ['value', 'key'];

	/**
	 * The directions a section may order in.
	 *
	 * @var list<string>
	 */
	public const DIRECTIONS = ['asc', 'desc'];

	/**
	 * The ordering options with a fixed set of values, and those values.
	 *
	 * @var array<string, list<string>>
	 */
	private const CHOICES = ['orderBy' => self::ORDER_FIELDS, 'direction' => self::DIRECTIONS];

	/**
	 * The label of the rest row when the section names none.
	 *
	 * @var string
	 */
	public const OTHER_LABEL = 'other';

	/**
	 * The options that order and cut a section's groups.
	 *
	 * @var list<string>
	 */
	public const OPTIONS = ['orderBy', 'direction', 'limit', 'other'];

	/**
	 * Refuse ordering options that are not understood, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an option has a value it cannot take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportUnrankedSection::problem() is a stateless check of the section.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertSection(array $section, int|string $index): void {
		$problem = (ReportUnrankedSection::problem(section: $section) ?? self::choiceProblem(section: $section)
			?? self::limitProblem(section: $section) ?? self::otherProblem(section: $section));
		if ($problem !== null) {
			throw new InvalidArgumentException(sprintf('Section %s: %s', (string)$index, $problem));
		}
	}//end assertSection()

	/**
	 * The groups ordered and cut as the section asks; unchanged when it asks neither.
	 *
	 * @param array<int, array<string, mixed>> $groups  The section's groups (`key`, `value`).
	 * @param array<string, mixed>             $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function ranked(array $groups, array $section): array {
		if (isset($section['orderBy']) === false && isset($section['limit']) === false) {
			return $groups;
		}

		$groups = self::sorted(groups: $groups, section: $section);
		$limit = ($section['limit'] ?? null);
		if (is_int($limit) === false || count($groups) <= $limit) {
			return $groups;
		}

		return self::cut(groups: $groups, section: $section);
	}//end ranked()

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
	 * The first `limit` groups and, unless the section has none, the rest row.
	 *
	 * @param array<int, array<string, mixed>> $groups  The sorted groups, more than `limit`.
	 * @param array<string, mixed>             $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function cut(array $groups, array $section): array {
		$limit = (int)$section['limit'];
		$kept = array_slice($groups, 0, $limit);
		$label = self::otherLabel(section: $section);
		if ($label === null) {
			return $kept;
		}

		$rest = array_column(array_slice($groups, $limit), 'value');
		$kept[] = ['key' => $label, 'value' => self::combined(values: $rest, metric: self::metricOf(section: $section)), 'other' => true];

		return $kept;
	}//end cut()

	/**
	 * The label of the rest row, or null when the section has none.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function otherLabel(array $section): ?string {
		$other = ($section['other'] ?? null);
		if ($other === false) {
			return null;
		}

		if (self::isLabel(value: $other) === true) {
			return $other;
		}

		return self::defaultOtherLabel(section: $section);
	}//end otherLabel()

	/**
	 * The default rest-row label, or null for an average, which has no rest row.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 */
	private static function defaultOtherLabel(array $section): ?string {
		if (self::averages(section: $section) === true) {
			return null;
		}

		return self::OTHER_LABEL;
	}//end defaultOtherLabel()

	/**
	 * The groups sorted on the section's field and direction, ties by key, groups without a number last.
	 *
	 * A limit without `orderBy` orders by value, highest first.
	 *
	 * @param array<int, array<string, mixed>> $groups  The groups.
	 * @param array<string, mixed>             $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted(array $groups, array $section): array {
		$byKey = (($section['orderBy'] ?? 'value') === 'key');
		$sign = self::sign(section: $section, byKey: $byKey);
		if ($byKey === true) {
			usort($groups, static fn (array $left, array $right): int => ($sign * strcmp(self::keyOf(group: $left), self::keyOf(group: $right))));
			return $groups;
		}

		usort($groups, static fn (array $left, array $right): int => self::byValue(pair: [$left, $right], sign: $sign));
		return $groups;
	}//end sorted()

	/**
	 * 1 for ascending, -1 for descending; by key the default is ascending, by value descending.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param bool                 $byKey   Whether the section orders by key.
	 *
	 * @return int
	 */
	private static function sign(array $section, bool $byKey): int {
		$default = 'desc';
		if ($byKey === true) {
			$default = 'asc';
		}

		if (($section['direction'] ?? $default) === 'desc') {
			return -1;
		}

		return 1;
	}//end sign()

	/**
	 * Compare two groups by figure in the given direction, then by key.
	 *
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>} $pair The two groups.
	 * @param int                                                    $sign 1 for ascending, -1 for descending.
	 *
	 * @return int
	 */
	private static function byValue(array $pair, int $sign): int {
		[$left, $right] = $pair;
		$order = self::compareValues(pair: [($left['value'] ?? null), ($right['value'] ?? null)], sign: $sign);
		if ($order !== 0) {
			return $order;
		}

		return strcmp(self::keyOf(group: $left), self::keyOf(group: $right));
	}//end byValue()

	/**
	 * Compare two figures in the given direction; a figure that is not a number goes last.
	 *
	 * @param array{0: mixed, 1: mixed} $pair The two figures.
	 * @param int                       $sign 1 for ascending, -1 for descending.
	 *
	 * @return int
	 */
	private static function compareValues(array $pair, int $sign): int {
		[$left, $right] = $pair;
		$leftIsNumber = self::isNumber(value: $left);
		$rightIsNumber = self::isNumber(value: $right);
		if ($leftIsNumber === false || $rightIsNumber === false) {
			return ((int)$rightIsNumber - (int)$leftIsNumber);
		}

		return ($sign * ($left <=> $right));
	}//end compareValues()

	/**
	 * The rest's figures combined by the section's metric; null when none is a number.
	 *
	 * @param array<int, mixed> $values The figures of the groups after the cut.
	 * @param string            $metric The section's metric.
	 *
	 * @return int|float|null
	 */
	private static function combined(array $values, string $metric): int|float|null {
		$numbers = array_values(array_filter($values, static fn (mixed $value): bool => self::isNumber(value: $value)));
		if ($numbers === []) {
			return null;
		}

		if ($metric === AggregationQuery::METRIC_MIN) {
			return min($numbers);
		}

		if ($metric === AggregationQuery::METRIC_MAX) {
			return max($numbers);
		}

		return array_sum($numbers);
	}//end combined()

	/**
	 * Whether a figure is a number.
	 *
	 * @param mixed $value The figure.
	 *
	 * @return bool
	 */
	private static function isNumber(mixed $value): bool {
		return (is_int($value) === true || is_float($value) === true);
	}//end isNumber()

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
	 * A group's key as text.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return string
	 */
	private static function keyOf(array $group): string {
		return (string)($group['key'] ?? '');
	}//end keyOf()

	/**
	 * The section's metric, count when it names none.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string
	 */
	private static function metricOf(array $section): string {
		return (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
	}//end metricOf()

	/**
	 * Whether the section averages.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 */
	private static function averages(array $section): bool {
		return self::metricOf(section: $section) === AggregationQuery::METRIC_AVG;
	}//end averages()
}//end class
