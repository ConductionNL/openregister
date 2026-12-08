<?php

/**
 * GroupLabels: the label names and zero placeholders of a grouped object metric
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability\Source;

/**
 * How a grouped `objectCount` / `objectSum` metric names its labels, and which
 * label sets it always reports.
 *
 * `labelMap` renames a group-by field to the Prometheus label it is reported
 * under, so moving a `tableCount` metric (column `status_code` mapped to
 * `status`) onto objects (property `statusCode`) keeps the label `status`.
 *
 * `zeroLabels` lists label sets that are always reported: a set that no group
 * produced is reported with the value 0, so a dashboard or alert rule sees a
 * series at zero rather than no series at all.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class GroupLabels {
	/**
	 * Group-by field => label name.
	 *
	 * @var array<string, string>
	 */
	private readonly array $labelMap;

	/**
	 * Label sets always reported.
	 *
	 * @var array<int, array<array-key, mixed>>
	 */
	private readonly array $zeroLabels;

	/**
	 * Read the labels from a descriptor's source block; a malformed map reads as
	 * absent (manifest validation refuses one before it gets here).
	 *
	 * @param array<string, mixed> $source The descriptor's source block.
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function __construct(array $source) {
		$labelMap = $source['labelMap'] ?? [];
		$zeroLabels = $source['zeroLabels'] ?? [];
		if (is_array($labelMap) === false) {
			$labelMap = [];
		}

		if (is_array($zeroLabels) === false) {
			$zeroLabels = [];
		}

		$this->labelMap = array_map('strval', array_filter($labelMap, 'is_scalar'));
		$this->zeroLabels = array_values(array_filter($zeroLabels, 'is_array'));
	}//end __construct()

	/**
	 * The label a group-by field is reported under.
	 *
	 * @param string $field The group-by field.
	 *
	 * @return string The label name.
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function labelFor(string $field): string {
		return ($this->labelMap[$field] ?? $field);
	}//end labelFor()

	/**
	 * The samples with a zero sample added for every declared label set that
	 * none of them carries.
	 *
	 * @param array<int, array{labels: array<string, string>, value: float|int}> $samples The grouped samples.
	 *
	 * @return array<int, array{labels: array<string, string>, value: float|int}>
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function withZeroPlaceholders(array $samples): array {
		foreach ($this->zeroLabels as $declared) {
			$labels = array_map('strval', array_filter($declared, 'is_scalar'));
			if ($this->carries(samples: $samples, labels: $labels) === false) {
				$samples[] = ['labels' => $labels, 'value' => 0];
			}
		}

		return $samples;
	}//end withZeroPlaceholders()

	/**
	 * Whether one of the samples carries exactly these labels, in any order.
	 *
	 * @param array<int, array{labels: array<string, string>, value: float|int}> $samples The samples.
	 * @param array<string, string>                                               $labels  The labels.
	 *
	 * @return bool
	 */
	private function carries(array $samples, array $labels): bool {
		ksort($labels);
		foreach ($samples as $sample) {
			$own = $sample['labels'];
			ksort($own);
			if ($own === $labels) {
				return true;
			}
		}

		return false;
	}//end carries()
}//end class
