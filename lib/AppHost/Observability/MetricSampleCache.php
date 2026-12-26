<?php

/**
 * OpenRegister AppHost — Metric sample cache
 *
 * Encodes the samples of a metric for the distributed cache and decodes a
 * cached payload back, refusing a payload that is not whole.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability;

use OCP\ICache;

/**
 * The cache payload of a metric's samples, kept apart from the engine that
 * collects them. A payload that does not decode to whole samples reads as
 * no cached payload, so the engine collects again.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
 */
final class MetricSampleCache {

	/**
	 * Read and decode a cached payload.
	 *
	 * @param ICache $cache    The distributed cache.
	 * @param string $cacheKey The entry key.
	 *
	 * @return MetricSample[]|null Null when there is no usable cached payload.
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
	 */
	public function cachedSamples(ICache $cache, string $cacheKey): ?array {
		$cached = $cache->get($cacheKey);
		if (is_string($cached) === false) {
			return null;
		}

		return $this->decodeSamples(payload: $cached);
	}//end cachedSamples()

	/**
	 * Encode samples for the cache.
	 *
	 * @param MetricSample[] $samples Samples.
	 *
	 * @return string JSON payload.
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
	 */
	public function encodeSamples(array $samples): string {
		$plain = [];
		foreach ($samples as $sample) {
			$plain[] = [
				'name' => $sample->name,
				'type' => $sample->type,
				'help' => $sample->help,
				'samples' => $sample->samples,
			];
		}

		return (string)json_encode($plain);
	}//end encodeSamples()

	/**
	 * Decode cached samples.
	 *
	 * @param string $payload JSON payload.
	 *
	 * @return MetricSample[]|null Null when the payload is unusable.
	 */
	private function decodeSamples(string $payload): ?array {
		$decoded = json_decode($payload, associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		$samples = array_map(fn (mixed $row): ?MetricSample => $this->decodeRow(row: $row), $decoded);
		if (in_array(null, $samples, true) === true) {
			return null;
		}

		return array_values($samples);
	}//end decodeSamples()

	/**
	 * Decode one cached sample row.
	 *
	 * @param mixed $row One decoded row.
	 *
	 * @return MetricSample|null Null when the row lacks name, type or samples.
	 */
	private function decodeRow(mixed $row): ?MetricSample {
		if (is_array($row) === false || isset($row['name'], $row['type'], $row['samples']) === false) {
			return null;
		}

		return new MetricSample(
			name: (string)$row['name'],
			type: (string)$row['type'],
			help: (string)($row['help'] ?? ''),
			samples: $this->arrayOrEmpty(value: $row['samples'])
		);
	}//end decodeRow()

	/**
	 * The value when it is an array, otherwise an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed, mixed> The array.
	 */
	private function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()
}//end class
