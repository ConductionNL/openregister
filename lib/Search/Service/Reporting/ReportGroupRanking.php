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
	 * The label of the rest row when the section names none.
	 *
	 * @var string
	 */
	public const OTHER_LABEL = 'other';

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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertSection(array $section, int|string $index): void {
		$orderBy = ($section['orderBy'] ?? null);
		if ($orderBy !== null && in_array(needle: $orderBy, haystack: self::ORDER_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('Section %s: `orderBy` MUST be one of: %s', (string)$index, implode(', ', self::ORDER_FIELDS)));
		}

		$direction = ($section['direction'] ?? null);
		if ($direction !== null && in_array(needle: $direction, haystack: self::DIRECTIONS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('Section %s: `direction` MUST be one of: %s', (string)$index, implode(', ', self::DIRECTIONS)));
		}

		$limit = ($section['limit'] ?? null);
		if ($limit !== null && (is_int($limit) === false || $limit < 1)) {
			throw new InvalidArgumentException(sprintf('Section %s: `limit` MUST be a whole number of 1 or more', (string)$index));
		}

		self::assertOther(section: $section, index: $index);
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
		$limit = ($section['limit'] ?? null);
		if (isset($section['orderBy']) === false && is_int($limit) === false) {
			return $groups;
		}

		$groups = self::sorted(groups: $groups, section: $section);
		if (is_int($limit) === false || count($groups) <= $limit) {
			return $groups;
		}

		$kept = array_slice($groups, 0, $limit);
		$label = self::otherLabel(section: $section);
		if ($label === null) {
			return $kept;
		}

		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$rest = array_column(array_slice($groups, $limit), 'value');
		$kept[] = ['key' => $label, 'value' => self::combined(values: $rest, metric: $metric), 'other' => true];

		return $kept;
	}//end ranked()

	/**
	 * Refuse an `other` that is neither a label nor false, and a named rest row on an average.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `other` cannot be honoured.
	 */
	private static function assertOther(array $section, int|string $index): void {
		if (array_key_exists('other', $section) === false || $section['other'] === false) {
			return;
		}

		if (is_string($section['other']) === false || trim($section['other']) === '') {
			throw new InvalidArgumentException(sprintf('Section %s: `other` MUST be a label or false', (string)$index));
		}

		if ((string)($section['metric'] ?? AggregationQuery::METRIC_COUNT) === AggregationQuery::METRIC_AVG) {
			throw new InvalidArgumentException(sprintf('Section %s: `other` cannot combine averages; set it to false', (string)$index));
		}
	}//end assertOther()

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

		if (is_string($other) === true && trim($other) !== '') {
			return $other;
		}

		if ((string)($section['metric'] ?? AggregationQuery::METRIC_COUNT) === AggregationQuery::METRIC_AVG) {
			return null;
		}

		return self::OTHER_LABEL;
	}//end otherLabel()

	/**
	 * The groups sorted on the section's field and direction, ties by key, groups without a number last.
	 *
	 * A limit without `orderBy` orders by value, highest first. Ordering by key
	 * defaults to ascending, by value to descending.
	 *
	 * @param array<int, array<string, mixed>> $groups  The groups.
	 * @param array<string, mixed>             $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted(array $groups, array $section): array {
		$field = (string)($section['orderBy'] ?? 'value');
		$default = 'desc';
		if ($field === 'key') {
			$default = 'asc';
		}

		$sign = 1;
		if ((string)($section['direction'] ?? $default) === 'desc') {
			$sign = -1;
		}

		usort(
			$groups,
			static function (array $left, array $right) use ($field, $sign): int {
				$byKey = strcmp((string)($left['key'] ?? ''), (string)($right['key'] ?? ''));
				if ($field === 'key') {
					return ($sign * $byKey);
				}

				$order = self::compareValues(left: ($left['value'] ?? null), right: ($right['value'] ?? null), sign: $sign);
				if ($order !== 0) {
					return $order;
				}

				return $byKey;
			}
		);

		return array_values($groups);
	}//end sorted()

	/**
	 * Compare two figures in the given direction; a figure that is not a number goes last.
	 *
	 * @param mixed $left  The first figure.
	 * @param mixed $right The second figure.
	 * @param int   $sign  1 for ascending, -1 for descending.
	 *
	 * @return int
	 */
	private static function compareValues(mixed $left, mixed $right, int $sign): int {
		$leftIsNumber = (is_int($left) === true || is_float($left) === true);
		$rightIsNumber = (is_int($right) === true || is_float($right) === true);
		if ($leftIsNumber === false || $rightIsNumber === false) {
			return ((int)$leftIsNumber - (int)$rightIsNumber) * -1;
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
		$numbers = array_values(array_filter($values, static fn (mixed $value): bool => is_int($value) === true || is_float($value) === true));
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
}//end class
