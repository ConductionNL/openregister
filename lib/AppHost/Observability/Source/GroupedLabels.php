<?php

/**
 * Label renames and zero placeholders for grouped metric sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability\Source;

/**
 * What a grouped descriptor's source block says about its labels, applied to
 * the samples a source counted (openregister#2308).
 *
 * `labelMap` publishes a group-by field under another label name, so a
 * tableCount descriptor moved to objectCount keeps its Prometheus labels.
 * `labelDefaults` gives an empty group value a name. `zeroLabels` lists label
 * sets that MUST be present: one the counting did not produce is emitted with
 * value 0, because `rate()` and `absent()` treat a missing series and a zero
 * series differently.
 *
 * @spec openspec/specs/apphost-observability/spec.md#requirement-grouped-metrics-keep-their-label-names-and-their-zero-series-req-aho-grp-001
 */
final class GroupedLabels {
	/**
	 * Rename and default the labels of counted samples.
	 *
	 * @param array<int, array{labels: array<string, string>, value: float|int}> $samples The counted samples, labelled by group-by field.
	 * @param array<string, mixed>                                               $source  The descriptor's source block.
	 *
	 * @return array<int, array{labels: array<string, string>, value: float|int}>
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-grouped-metrics-keep-their-label-names-and-their-zero-series-req-aho-grp-001
	 */
	public static function relabelled(array $samples, array $source): array {
		$map      = self::stringMap(value: ($source['labelMap'] ?? null));
		$defaults = self::stringMap(value: ($source['labelDefaults'] ?? null));
		if ($map === [] && $defaults === []) {
			return $samples;
		}

		foreach ($samples as $index => $sample) {
			$labels = self::defaulted(labels: $sample['labels'], defaults: $defaults);
			$samples[$index]['labels'] = self::renamed(labels: $labels, map: $map);
		}

		return $samples;
	}//end relabelled()

	/**
	 * Add a zero sample for every declared label set the samples lack.
	 *
	 * @param array<int, array{labels: array<string, string>, value: float|int}> $samples The samples, under their published label names.
	 * @param array<string, mixed>                                               $source  The descriptor's source block.
	 *
	 * @return array<int, array{labels: array<string, string>, value: float|int}>
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-grouped-metrics-keep-their-label-names-and-their-zero-series-req-aho-grp-001
	 */
	public static function withZeroes(array $samples, array $source): array {
		$present = self::presentKeys(samples: $samples);
		foreach (self::declaredSets(source: $source) as $labels) {
			$key = self::key(labels: $labels);
			if (isset($present[$key]) === true) {
				continue;
			}

			$samples[]     = ['labels' => $labels, 'value' => 0];
			$present[$key] = true;
		}

		return $samples;
	}//end withZeroes()

	/**
	 * Labels with an empty value given the default name for its field.
	 *
	 * @param array<string, string> $labels   The labels, keyed by group-by field.
	 * @param array<string, string> $defaults Field => name for an empty value.
	 *
	 * @return array<string, string>
	 */
	private static function defaulted(array $labels, array $defaults): array {
		foreach ($labels as $field => $value) {
			if ($value === '') {
				$labels[$field] = ($defaults[$field] ?? $value);
			}
		}

		return $labels;
	}//end defaulted()

	/**
	 * Labels with each field published under its mapped name, in the same order.
	 *
	 * @param array<string, string> $labels The labels, keyed by group-by field.
	 * @param array<string, string> $map    Field => published label name.
	 *
	 * @return array<string, string>
	 */
	private static function renamed(array $labels, array $map): array {
		$renamed = [];
		foreach ($labels as $field => $value) {
			$renamed[($map[$field] ?? $field)] = $value;
		}

		return $renamed;
	}//end renamed()

	/**
	 * The keys of the label sets the samples already carry.
	 *
	 * @param array<int, array{labels: array<string, string>, value: float|int}> $samples The samples.
	 *
	 * @return array<string, true>
	 */
	private static function presentKeys(array $samples): array {
		$present = [];
		foreach ($samples as $sample) {
			$present[self::key(labels: $sample['labels'])] = true;
		}

		return $present;
	}//end presentKeys()

	/**
	 * The non-empty label sets the source block declares under `zeroLabels`.
	 *
	 * @param array<string, mixed> $source The descriptor's source block.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function declaredSets(array $source): array {
		$declared = ($source['zeroLabels'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		$sets = [];
		foreach ($declared as $set) {
			$labels = self::stringMap(value: $set);
			if ($labels !== []) {
				$sets[] = $labels;
			}
		}

		return $sets;
	}//end declaredSets()

	/**
	 * An order-independent key for a label set.
	 *
	 * @param array<string, string> $labels The labels.
	 *
	 * @return string
	 */
	private static function key(array $labels): string {
		ksort($labels);
		return (string)json_encode($labels);
	}//end key()

	/**
	 * A validated string => scalar map as string => string; anything else is empty.
	 *
	 * @param mixed $value The map from the source block.
	 *
	 * @return array<string, string>
	 */
	private static function stringMap(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$map = [];
		foreach ($value as $key => $item) {
			if (is_string($key) === true && is_scalar($item) === true) {
				$map[$key] = (string)$item;
			}
		}

		return $map;
	}//end stringMap()
}//end class
