<?php

/**
 * ReportNestedSums — a grouped report section over counts that nested items carry.
 *
 * Some records are already aggregated: a daily roll-up holds a list of pages,
 * each with its view count, and a map of devices to counts. The aggregation
 * runner counts objects and cannot add up a number inside each item, so the
 * section's objects are read with the caller's rights by `ReportRowReader`
 * and summed here:
 *
 *   - `items`   a property holding a list of objects; every item is one input
 *               row, `groupBy` names a field of the item and `field` the
 *               number summed per group;
 *   - `entries` a property holding a map of counts; every key is a group and
 *               its number is summed.
 *
 * An item or entry whose number is missing or not a number adds nothing.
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
 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Sums the numbers of nested items or map entries per group, with the caller's rights.
 *
 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
 */
class ReportNestedSums {
	/**
	 * The section keys that make a grouped section sum nested numbers, as array keys.
	 */
	public const KEYS = ['items' => true, 'entries' => true];

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the section's objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
	) {
	}//end __construct()

	/**
	 * Whether a section sums nested items or entries.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	public static function applies(array $section): bool {
		return array_intersect_key($section, self::KEYS) !== [];
	}//end applies()

	/**
	 * Refuse a nested section that cannot be answered, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section names both, a non-sum metric, or misses a field it needs.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	public static function assertSection(array $section, int|string $index): void {
		if (self::applies(section: $section) === false) {
			return;
		}

		$prefix = sprintf('Section %s: ', (string)$index);
		if ((string)($section['type'] ?? 'grouped') !== 'grouped' || is_string($section['columnBy'] ?? null) === true) {
			throw new InvalidArgumentException($prefix.'`items` and `entries` MUST be on a grouped section without `columnBy`');
		}

		if (count(array_intersect_key($section, self::KEYS)) > 1) {
			throw new InvalidArgumentException($prefix.'name either `items` or `entries`, not both');
		}

		if ((string)($section['metric'] ?? 'sum') !== 'sum') {
			throw new InvalidArgumentException($prefix.'`items` and `entries` MUST use `metric: "sum"`');
		}

		self::assertNamed(section: $section, prefix: $prefix);
	}//end assertSection()

	/**
	 * Refuse a nested section that misses a field it reads.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $prefix  The start of the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `items`, `groupBy`, `field` or `entries` is missing or empty.
	 */
	private static function assertNamed(array $section, string $prefix): void {
		$required = ['entries'];
		if (array_key_exists('items', $section) === true) {
			$required = ['items', 'groupBy', 'field'];
		}

		foreach ($required as $name) {
			if (is_string($section[$name] ?? null) === false || $section[$name] === '') {
				throw new InvalidArgumentException($prefix.'`'.$name.'` MUST name a field');
			}
		}
	}//end assertNamed()

	/**
	 * The summed groups of a nested section over the period-narrowed filter, as `[{key, value}]`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array{key: string, value: int|float}>
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the property.
	 * @throws InvalidArgumentException When the section is malformed, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	public function groups(ReportSectionSource $source, array $section, array $filter): array {
		self::assertSection(section: $section, index: (string)($section['key'] ?? $section['title'] ?? '?'));
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$property = (string)($section['items'] ?? $section['entries']);

		return self::sum(rows: $this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: [$property]), section: $section);
	}//end groups()

	/**
	 * The summed groups over rendered objects, in the order each key first appears.
	 *
	 * @param iterable<array<string, mixed>> $rows    The rendered objects.
	 * @param array<string, mixed>           $section The section: `items`, `groupBy` and `field`, or `entries`.
	 *
	 * @return array<int, array{key: string, value: int|float}>
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
	 */
	public static function sum(iterable $rows, array $section): array {
		$sums = [];
		foreach ($rows as $row) {
			foreach (self::pairs(row: $row, section: $section) as [$key, $number]) {
				$sums[$key] = self::add(left: ($sums[$key] ?? 0), right: $number);
			}
		}

		$groups = [];
		foreach ($sums as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		return $groups;
	}//end sum()

	/**
	 * The `[key, number]` pairs one object contributes; items or entries without a number add none.
	 *
	 * @param array<string, mixed> $row     The rendered object.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return list<array{0: string, 1: int|float}>
	 */
	private static function pairs(array $row, array $section): array {
		if (array_key_exists('items', $section) === true) {
			return self::itemPairs(list: ReportRowFields::valueOf(row: $row, field: (string)$section['items']), section: $section);
		}

		$map = ReportRowFields::valueOf(row: $row, field: (string)$section['entries']);
		if (is_array($map) === false) {
			return [];
		}

		$pairs = [];
		foreach ($map as $key => $number) {
			if (is_numeric($number) === true) {
				$pairs[] = [(string)$key, self::number(value: $number)];
			}
		}

		return $pairs;
	}//end pairs()

	/**
	 * The `[key, number]` pairs of a list of items; an item without a key or a number adds none.
	 *
	 * @param mixed                $list    The property's value.
	 * @param array<string, mixed> $section The section, for `groupBy` and `field`.
	 *
	 * @return list<array{0: string, 1: int|float}>
	 */
	private static function itemPairs(mixed $list, array $section): array {
		if (is_array($list) === false) {
			return [];
		}

		$pairs = [];
		foreach ($list as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$key = ($item[(string)$section['groupBy']] ?? null);
			$number = ($item[(string)$section['field']] ?? null);
			if (is_scalar($key) === true && is_numeric($number) === true) {
				$pairs[] = [(string)$key, self::number(value: $number)];
			}
		}

		return $pairs;
	}//end itemPairs()

	/**
	 * The sum of two numbers: an int while both are ints, else a float.
	 *
	 * @param int|float $left  The running sum.
	 * @param int|float $right The number to add.
	 *
	 * @return int|float
	 */
	private static function add(int|float $left, int|float $right): int|float {
		if (is_int($left) === true && is_int($right) === true) {
			return ($left + $right);
		}

		return ((float)$left + (float)$right);
	}//end add()

	/**
	 * A numeric value as int when it is whole and integral, else float.
	 *
	 * @param int|float|string $value The numeric value.
	 *
	 * @return int|float
	 */
	private static function number(int|float|string $value): int|float {
		if (is_int($value) === true) {
			return $value;
		}

		if (is_string($value) === true && preg_match('/^-?\d+$/', $value) === 1) {
			return (int)$value;
		}

		return (float)$value;
	}//end number()
}//end class
