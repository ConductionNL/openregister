<?php

/**
 * Orders and cuts the groups of a multi-metric section on its columns.
 *
 * `orderBy` is a list of `{as, direction}` entries naming columns by their key
 * (`direction` is `desc` unless the entry says `asc`); a tie on one column falls
 * to the next, then to the group key ascending. `limit` keeps the first groups
 * after that order, and the number of groups before the cut is reported.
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

/**
 * Column ordering and cut for a section that lists several metrics per group.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupedColumns {

	/**
	 * The sort sign of each ordering direction.
	 *
	 * @var array<string, int>
	 */
	private const SIGNS = ['asc' => 1, 'desc' => -1];

	/**
	 * Whether the section orders on columns: its `orderBy` is a list.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function orders(array $section): bool {
		return (is_array($section['orderBy'] ?? null) === true);
	}//end orders()

	/**
	 * Refuse an `orderBy` that names a column the section does not list, or a bad direction or limit.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $metrics The section's checked metrics.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the ordering cannot be applied.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function assertValid(array $section, array $metrics): void {
		if (self::orders(section: $section) === false) {
			return;
		}

		self::assertListed(entries: self::entries(section: $section), columns: array_column($metrics, 'as'));
		$limit = ($section['limit'] ?? null);
		if ($limit !== null && (is_int($limit) === false || $limit < 1)) {
			throw new InvalidArgumentException('`limit` MUST be a whole number of 1 or more');
		}
	}//end assertValid()

	/**
	 * Refuse an ordering entry whose column the section does not list.
	 *
	 * @param array<int, array{as: string, sign: int}> $entries The ordering entries.
	 * @param array<int, mixed>                        $columns The column keys the section lists.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an entry names a column the section does not list.
	 */
	private static function assertListed(array $entries, array $columns): void {
		foreach ($entries as $entry) {
			if (in_array($entry['as'], $columns, true) === false) {
				throw new InvalidArgumentException(sprintf('`orderBy` names the column `%s`, which the section does not list.', $entry['as']));
			}
		}
	}//end assertListed()

	/**
	 * The groups ordered on the columns and cut after `limit`, with the number of groups before the cut.
	 *
	 * @param array<int, array<string, mixed>> $groups  The groups, each with its `values` by column key.
	 * @param array<string, mixed>             $section The section.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, total: int}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function ranked(array $groups, array $section): array {
		$total = count($groups);
		if (self::orders(section: $section) === false) {
			return ['groups' => $groups, 'total' => $total];
		}

		$entries = self::entries(section: $section);
		usort($groups, static fn (array $left, array $right): int => self::compare(pair: [$left, $right], entries: $entries));
		$limit = ($section['limit'] ?? null);
		if (is_int($limit) === true) {
			$groups = array_slice($groups, 0, $limit);
		}

		return ['groups' => $groups, 'total' => $total];
	}//end ranked()

	/**
	 * The ordering entries, each as `{as, sign}`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array{as: string, sign: int}>
	 *
	 * @throws InvalidArgumentException When an entry is neither a column key nor `{as, direction}`.
	 */
	private static function entries(array $section): array {
		return array_map(
			static fn (mixed $entry): array => self::entry(entry: $entry),
			array_values((array)$section['orderBy'])
		);
	}//end entries()

	/**
	 * One ordering entry as `{as, sign}`: a column key sorts descending, `{as, direction}` as it says.
	 *
	 * @param mixed $entry A column key or `{as, direction}`.
	 *
	 * @return array{as: string, sign: int}
	 *
	 * @throws InvalidArgumentException When the entry is neither a column key nor `{as, direction}`.
	 */
	private static function entry(mixed $entry): array {
		$column    = $entry;
		$direction = 'desc';
		if (is_array($entry) === true) {
			$column    = ($entry['as'] ?? null);
			$direction = ($entry['direction'] ?? 'desc');
		}

		if (is_string($column) === false || $column === '' || in_array($direction, ['asc', 'desc'], true) === false) {
			throw new InvalidArgumentException('`orderBy` entries MUST be a column key or `{as, direction}` with `asc` or `desc`.');
		}

		return ['as' => $column, 'sign' => self::SIGNS[$direction]];
	}//end entry()

	/**
	 * Two groups compared column by column, then by key ascending.
	 *
	 * @param array<int, array<string, mixed>>   $pair    The two groups.
	 * @param array<int, array{as: string, sign: int}> $entries The ordering entries.
	 *
	 * @return int
	 */
	private static function compare(array $pair, array $entries): int {
		[$left, $right] = $pair;
		foreach ($entries as $entry) {
			$order = ($entry['sign'] * (self::numberOf(group: $left, column: $entry['as']) <=> self::numberOf(group: $right, column: $entry['as'])));
			if ($order !== 0) {
				return $order;
			}
		}

		return strcmp((string)($left['key'] ?? ''), (string)($right['key'] ?? ''));
	}//end compare()

	/**
	 * A group's value in a column as a number; a missing or non-numeric one sorts as 0.
	 *
	 * @param array<string, mixed> $group  The group.
	 * @param string               $column The column key.
	 *
	 * @return int|float
	 */
	private static function numberOf(array $group, string $column): int|float {
		$value = ($group['values'][$column] ?? 0);

		if (is_numeric($value) === true) {
			return (float)$value;
		}

		return 0;
	}//end numberOf()
}//end class
