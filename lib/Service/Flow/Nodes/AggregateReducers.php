<?php

/**
 * The grouping and the reducers of the aggregate node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowItems;

/**
 * Groups items by field values and reduces each group.
 *
 * Absent and null values are skipped by every reducer except `count` without
 * a path, which counts the items. A reducer over no values answers null
 * (sum: 0, collect and ranges: an empty list), so an empty group still has
 * every output field.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowFieldPath is a stateless helper over its arguments.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
final class AggregateReducers {

	/**
	 * The reducers a step may name.
	 *
	 * @var array<int, string>
	 */
	public const OPS = ['sum', 'min', 'max', 'count', 'collect', 'ranges'];

	/**
	 * The groups of a list of items, in first-seen order.
	 *
	 * @param array             $items   The items.
	 * @param array<int,string> $groupBy The group field paths.
	 *
	 * @return list<array{key: array<string, mixed>, records: list<array>, first: int}> The groups.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public function groups(array $items, array $groupBy): array {
		$groups = [];
		foreach (array_values($items) as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$key  = self::groupKey(json: $json, groupBy: $groupBy);
			$hash = json_encode($key);
			$groups[$hash] ??= ['key' => $key, 'records' => [], 'first' => $index];
			$groups[$hash]['records'][] = $json;
		}

		return array_values($groups);
	}//end groups()

	/**
	 * The group fields of one item's json, by path.
	 *
	 * @param array             $json    The item's json.
	 * @param array<int,string> $groupBy The group field paths.
	 *
	 * @return array<string, mixed> The values at the group paths.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	private static function groupKey(array $json, array $groupBy): array {
		$key = [];
		foreach ($groupBy as $path) {
			$key[$path] = FlowFieldPath::read(json: $json, path: $path);
		}

		return $key;
	}//end groupKey()

	/**
	 * One group reduced to one record: the group fields at their paths plus every reducer's output.
	 *
	 * @param array{key: array<string, mixed>, records: list<array>} $group    The group.
	 * @param array<string, array<string, mixed>>                    $reducers The validated reducers.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public function reduce(array $group, array $reducers): array {
		$record = [];
		foreach ($group['key'] as $path => $value) {
			FlowFieldPath::assign(json: $record, write: new FieldAssignment(path: (string)$path, value: $value));
		}

		foreach ($reducers as $name => $reducer) {
			$record[(string)$name] = $this->apply(records: $group['records'], reducer: $reducer);
		}

		return $record;
	}//end reduce()

	/**
	 * One reducer over the records of a group.
	 *
	 * @param list<array>          $records The records.
	 * @param array<string, mixed> $reducer The reducer.
	 *
	 * @return mixed The reduced value.
	 */
	private function apply(array $records, array $reducer): mixed {
		$op = (string)$reducer['op'];
		if ($op === 'ranges') {
			return (new AggregateRanges())->ranges(records: $records, reducer: $reducer);
		}

		if ($op === 'count' && trim((string)($reducer['path'] ?? '')) === '') {
			return count($records);
		}

		return self::reduced(values: self::values(records: $records, path: (string)($reducer['path'] ?? '')), reducer: $reducer);
	}//end apply()

	/**
	 * Reduce the values a path read from a group with the reducer's op.
	 *
	 * @param array<int, mixed>    $values  The values.
	 * @param array<string, mixed> $reducer The reducer: op, and round or unique where they apply.
	 *
	 * @return mixed The reduced value.
	 */
	private static function reduced(array $values, array $reducer): mixed {
		return match ((string)$reducer['op']) {
			'sum' => self::sum(values: $values, decimals: $reducer['round'] ?? null),
			'min' => self::extreme(values: $values, highest: false),
			'max' => self::extreme(values: $values, highest: true),
			'count' => count($values),
			default => self::collect(values: $values, unique: (($reducer['unique'] ?? false) === true)),
		};
	}//end reduced()

	/**
	 * The non-null values at a path across records; the whole record when the path is empty.
	 *
	 * @param list<array> $records The records.
	 * @param string      $path    The dotted path, or empty.
	 *
	 * @return list<mixed> The values.
	 */
	private static function values(array $records, string $path): array {
		if (trim($path) === '') {
			return $records;
		}

		$values = [];
		foreach ($records as $record) {
			$value = FlowFieldPath::read(json: $record, path: $path);
			if ($value !== null) {
				$values[] = $value;
			}
		}

		return $values;
	}//end values()

	/**
	 * The sum of the numeric values, optionally rounded.
	 *
	 * @param list<mixed> $values   The values; non-numeric ones are skipped.
	 * @param mixed       $decimals The decimals to round to, or null.
	 *
	 * @return float The sum.
	 */
	private static function sum(array $values, mixed $decimals): float {
		$sum = 0.0;
		foreach ($values as $value) {
			if (is_numeric($value) === true) {
				$sum += (float)$value;
			}
		}

		if (is_int($decimals) === true) {
			return round($sum, $decimals);
		}

		return $sum;
	}//end sum()

	/**
	 * The lowest or highest value: numbers compare as numbers, anything else as strings (ISO dates sort that way).
	 *
	 * @param list<mixed> $values  The values.
	 * @param bool        $highest True for the maximum.
	 *
	 * @return mixed The extreme, or null when there are no scalar values.
	 */
	private static function extreme(array $values, bool $highest): mixed {
		$sign = 1;
		if ($highest === false) {
			$sign = -1;
		}

		$best = null;
		foreach (array_filter($values, 'is_scalar') as $value) {
			if ($best === null || $sign * self::compare(left: $value, right: $best) > 0) {
				$best = $value;
			}
		}

		return $best;
	}//end extreme()

	/**
	 * Compare two scalars: numerically when both are numeric, else as strings.
	 *
	 * @param int|float|string|bool $left  The left value.
	 * @param int|float|string|bool $right The right value.
	 *
	 * @return int Negative, zero or positive.
	 */
	private static function compare(int|float|string|bool $left, int|float|string|bool $right): int {
		if (is_numeric($left) === true && is_numeric($right) === true) {
			return ((float)$left <=> (float)$right);
		}

		return strcmp((string)$left, (string)$right);
	}//end compare()

	/**
	 * The values as a list, optionally without repeats.
	 *
	 * @param list<mixed> $values The values.
	 * @param bool        $unique Whether to drop repeated values.
	 *
	 * @return list<mixed> The list.
	 */
	private static function collect(array $values, bool $unique): array {
		if ($unique === false) {
			return $values;
		}

		// Keyed by encoding, so the first of each repeat keeps its place; wrapped, so a null value counts as seen.
		$out = [];
		foreach ($values as $value) {
			$out[json_encode($value)] ??= [$value];
		}

		return array_column(array_values($out), 0);
	}//end collect()
}//end class
