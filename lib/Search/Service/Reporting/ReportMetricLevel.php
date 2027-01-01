<?php

/**
 * The threshold level of a calculated metric: green, yellow, red or any name
 * the template gives, chosen by the highest `min` the value reaches.
 *
 * `[{min: 90, level: "green"}, {min: 75, level: "yellow"}, {level: "red"}]`
 * reads 85 as yellow. An entry without `min` is the level below every other;
 * a value of null (a division by zero) has no level.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Validates thresholds and picks a value's level.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricLevel {
	/**
	 * Parse a metric section's expression and thresholds before anything is read;
	 * a metric that counts a `condition` has no expression.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the expression or the thresholds are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function assertMetricSection(array $section): void {
		if (($section['type'] ?? null) !== 'metric') {
			return;
		}

		if (is_string($section['condition'] ?? null) === false) {
			new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		}

		self::thresholds(thresholds: ($section['thresholds'] ?? []));
	}//end assertMetricSection()

	/**
	 * The thresholds, validated, highest `min` first and the floor last.
	 *
	 * @param mixed $thresholds The section's `thresholds`.
	 *
	 * @return array<int, array{level: string, min: float|null}>
	 *
	 * @throws InvalidArgumentException When an entry has no level or a non-numeric min.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function thresholds(mixed $thresholds): array {
		if ($thresholds === null || $thresholds === []) {
			return [];
		}

		if (is_array($thresholds) === false || array_is_list($thresholds) === false) {
			throw new InvalidArgumentException('`thresholds` MUST be a list of {min?, level}');
		}

		$out = array_map(static fn (mixed $entry): array => self::threshold(entry: $entry), $thresholds);

		usort(
			$out,
			static fn (array $left, array $right): int => (($right['min'] ?? -INF) <=> ($left['min'] ?? -INF))
		);

		return $out;
	}//end thresholds()

	/**
	 * One threshold entry, validated: a named level and an optional numeric min.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return array{level: string, min: float|null}
	 *
	 * @throws InvalidArgumentException When the entry has no level or a non-numeric min.
	 */
	private static function threshold(mixed $entry): array {
		$level = self::levelName(entry: $entry);

		return ['level' => $level, 'min' => self::minimum(min: ($entry['min'] ?? null), level: $level)];
	}//end threshold()

	/**
	 * The level an entry names, trimmed.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the entry is not a map or names no level.
	 */
	private static function levelName(mixed $entry): string {
		$level = '';
		if (is_array($entry) === true) {
			$level = trim((string)($entry['level'] ?? ''));
		}

		if ($level === '') {
			throw new InvalidArgumentException('Every threshold MUST name a `level`');
		}

		return $level;
	}//end levelName()

	/**
	 * An entry's optional min as a number.
	 *
	 * @param mixed  $min   The entry's `min`.
	 * @param string $level The level it belongs to, for the message.
	 *
	 * @return float|null
	 *
	 * @throws InvalidArgumentException When the min is set and not numeric.
	 */
	private static function minimum(mixed $min, string $level): float|null {
		if ($min === null) {
			return null;
		}

		if (is_numeric($min) === false) {
			throw new InvalidArgumentException(sprintf('Threshold "%s" has a `min` that is not a number', $level));
		}

		return (float)$min;
	}//end minimum()

	/**
	 * The level a value reaches, or null without thresholds or a value.
	 *
	 * @param float|null                                      $value      The value.
	 * @param array<int, array{level: string, min: float|null}> $thresholds Validated thresholds.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function levelOf(float|null $value, array $thresholds): string|null {
		if ($value === null) {
			return null;
		}

		foreach ($thresholds as $threshold) {
			if ($threshold['min'] === null || $value >= $threshold['min']) {
				return $threshold['level'];
			}
		}

		return null;
	}//end levelOf()
}//end class
