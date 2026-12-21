<?php

/**
 * The `ranges` reducer of the aggregate node: dated records merged into periods.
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

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use Exception;

/**
 * Merges dated records into ranges, bridging gaps of at most `gapDays` days.
 *
 * A record joins the open range when its day lies at most `gapDays` days after
 * the range's last day; otherwise it starts a new range. With `gapDays: 3` a
 * Friday and the following Monday form one range, a week apart do not. Only
 * the first ten characters of the date are read, so `2026-01-09T08:00:00+01:00`
 * counts as `2026-01-09`. Records without a readable date are skipped.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowFieldPath is a stateless helper over its arguments.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
final class AggregateRanges {

	/**
	 * The ranges of a group's records.
	 *
	 * @param list<array>          $records The records.
	 * @param array<string, mixed> $reducer The reducer: `dateField`, optional `valueField`, `gapDays` (default 0) and `round`.
	 *
	 * @return list<array{start: string, end: string, count: int, sum?: float}> The ranges, earliest first.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public function ranges(array $records, array $reducer): array {
		$valueField = trim((string)($reducer['valueField'] ?? ''));
		$gapDays    = (int)($reducer['gapDays'] ?? 0);
		$ranges     = [];
		foreach (self::dated(records: $records, dateField: (string)$reducer['dateField'], valueField: $valueField) as [$day, $value]) {
			$last = array_key_last($ranges);
			if ($last !== null && self::daysBetween(from: $ranges[$last]['end'], to: $day) <= $gapDays) {
				$ranges[$last]['end'] = max($ranges[$last]['end'], $day);
				$ranges[$last]['count']++;
				$ranges[$last]['sum'] += $value;
				continue;
			}

			$ranges[] = ['start' => $day, 'end' => $day, 'count' => 1, 'sum' => $value];
		}

		return array_map(
			static fn (array $range): array => self::finish(range: $range, valueField: $valueField, decimals: $reducer['round'] ?? null),
			$ranges
		);
	}//end ranges()

	/**
	 * The records as [day, value] pairs, sorted by day then value.
	 *
	 * @param list<array> $records    The records.
	 * @param string      $dateField  The date path.
	 * @param string      $valueField The value path, or empty.
	 *
	 * @return list<array{0: string, 1: float}> The pairs.
	 */
	private static function dated(array $records, string $dateField, string $valueField): array {
		$pairs = [];
		foreach ($records as $record) {
			$day = self::day(value: FlowFieldPath::read(json: $record, path: $dateField));
			if ($day === null) {
				continue;
			}

			$value = 0.0;
			if ($valueField !== '' && is_numeric(FlowFieldPath::read(json: $record, path: $valueField)) === true) {
				$value = (float)FlowFieldPath::read(json: $record, path: $valueField);
			}

			$pairs[] = [$day, $value];
		}

		sort($pairs);

		return $pairs;
	}//end dated()

	/**
	 * The day (Y-m-d) of a date value, or null when it is none.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The day.
	 */
	private static function day(mixed $value): ?string {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		return substr($value, 0, 10);
	}//end day()

	/**
	 * Whole days from one day to a later one.
	 *
	 * @param string $from The earlier day (Y-m-d).
	 * @param string $to   The later day (Y-m-d).
	 *
	 * @return int The days; a day that does not parse counts as far apart.
	 */
	private static function daysBetween(string $from, string $to): int {
		try {
			return (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');
		} catch (Exception) {
			return PHP_INT_MAX;
		}
	}//end daysBetween()

	/**
	 * A range as the step emits it: the sum only when a value field is named.
	 *
	 * @param array{start: string, end: string, count: int, sum: float} $range      The range.
	 * @param string                                                         $valueField The value path, or empty.
	 * @param mixed                                                          $decimals   The decimals to round the sum to, or null.
	 *
	 * @return array{start: string, end: string, count: int, sum?: float} The range.
	 */
	private static function finish(array $range, string $valueField, mixed $decimals): array {
		if ($valueField === '') {
			unset($range['sum']);
			return $range;
		}

		if (is_int($decimals) === true) {
			$range['sum'] = round($range['sum'], $decimals);
		}

		return $range;
	}//end finish()
}//end class
