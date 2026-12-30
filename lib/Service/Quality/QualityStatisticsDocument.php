<?php

/**
 * OpenRegister QualityStatisticsDocument
 *
 * Reads the quality statistics out of the report engine's json render of `quality-statistics`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use RuntimeException;

/**
 * Turns the engine's json document into the stats route's response.
 *
 * The route keeps its shape: `average`, `total`, `buckets` (good, fair, poor) and a
 * ten-bucket `histogram` of `{min, max, count}` over `[0, 1]`. The template's
 * sections are `average` (a metric), `buckets` (classify) and `histogram`; the
 * total is the histogram's sum, which counts exactly the objects with a score.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityStatisticsDocument {
	/**
	 * The status buckets the route reports, in order.
	 *
	 * @var array<int, string>
	 */
	private const STATUSES = ['good', 'fair', 'poor'];

	/**
	 * The statistics in the route's shape.
	 *
	 * @param array<string, mixed> $document The engine's json document.
	 *
	 * @return array{average: float|null, total: int, buckets: array<string, int>, histogram: array<int, array{min: float, max: float, count: int}>}
	 *
	 * @throws RuntimeException When the document lacks one of the template's sections.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function statistics(array $document): array {
		$histogram = $this->histogram(groups: $this->groups(document: $document, key: 'histogram'));
		$average = ($this->groups(document: $document, key: 'average')[0]['value'] ?? null);
		if (is_numeric($average) === true) {
			$average = (float)$average;
		}

		return [
			'average' => $average,
			'total' => array_sum(array_column($histogram, 'count')),
			'buckets' => $this->buckets(groups: $this->groups(document: $document, key: 'buckets')),
			'histogram' => $histogram,
		];
	}//end statistics()

	/**
	 * The groups of the section with a key.
	 *
	 * @param array<string, mixed> $document The json document.
	 * @param string               $key      The section key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When there is no such section.
	 */
	private function groups(array $document, string $key): array {
		foreach ((array)($document['sections'] ?? []) as $section) {
			if (is_array($section) === true && ($section['key'] ?? null) === $key) {
				return array_values((array)($section['groups'] ?? []));
			}
		}

		throw new RuntimeException('The quality statistics report has no section '.$key);
	}//end groups()

	/**
	 * The count per status; `unscored` and any other label are left out.
	 *
	 * @param array<int, array<string, mixed>> $groups The classify section's groups.
	 *
	 * @return array<string, int>
	 */
	private function buckets(array $groups): array {
		$counts = array_column($groups, 'value', 'key');
		$buckets = [];
		foreach (self::STATUSES as $status) {
			$buckets[$status] = (int)($counts[$status] ?? 0);
		}

		return $buckets;
	}//end buckets()

	/**
	 * The histogram groups as `{min, max, count}`, bucket `i` spanning `[i/n, (i+1)/n)`.
	 *
	 * @param array<int, array<string, mixed>> $groups The histogram section's groups, in bucket order.
	 *
	 * @return array<int, array{min: float, max: float, count: int}>
	 */
	private function histogram(array $groups): array {
		$width = (1.0 / (float)max(1, count($groups)));
		$histogram = [];
		foreach ($groups as $index => $group) {
			$histogram[] = [
				'min' => round(((float)$index * $width), 4),
				'max' => round(((float)($index + 1) * $width), 4),
				'count' => (int)($group['value'] ?? 0),
			];
		}

		return $histogram;
	}//end histogram()
}//end class
