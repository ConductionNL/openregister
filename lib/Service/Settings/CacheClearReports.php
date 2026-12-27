<?php

/**
 * OpenRegister cache clear reports.
 *
 * Builds the result arrays the cache settings handler returns for a names-cache
 * clear, a names-cache warm-up and a schema-cache clear, from the statistics
 * either side of the operation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

/**
 * The result arrays of the cache clear and warm-up operations.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
 */
class CacheClearReports {

	/**
	 * The result of a names-cache clear: how many names went, and the statistics either side.
	 *
	 * @param array<string, mixed> $before The statistics before the clear.
	 * @param array<string, mixed> $after  The statistics after the clear.
	 *
	 * @return array<string, mixed> The result.
	 */
	public function namesCleared(array $before, array $after): array {
		$beforeNames = $this->nameHitStats(stats: $before);
		$afterNames = $this->nameHitStats(stats: $after);

		return [
			'service' => 'names',
			'cleared' => $beforeNames['name_cache_size'] - $afterNames['name_cache_size'],
			'before' => $beforeNames,
			'after' => $afterNames,
			'success' => true,
		];
	}//end namesCleared()

	/**
	 * The names-cache size, hits and misses out of the object cache statistics.
	 *
	 * @param array<string, mixed> $stats The object cache statistics.
	 *
	 * @return array{name_cache_size: mixed, name_hits: mixed, name_misses: mixed}
	 */
	private function nameHitStats(array $stats): array {
		return [
			'name_cache_size' => $stats['name_cache_size'] ?? 0,
			'name_hits' => $stats['name_hits'] ?? 0,
			'name_misses' => $stats['name_misses'] ?? 0,
		];
	}//end nameHitStats()

	/**
	 * The names-cache size and warm-up count out of the object cache statistics.
	 *
	 * @param array<string, mixed> $stats The object cache statistics.
	 *
	 * @return array{name_cache_size: mixed, name_warmups: mixed}
	 */
	public function nameWarmupStats(array $stats): array {
		return [
			'name_cache_size' => $stats['name_cache_size'] ?? 0,
			'name_warmups' => $stats['name_warmups'] ?? 0,
		];
	}//end nameWarmupStats()

	/**
	 * The report of a schema cache clear, from the statistics either side of it.
	 *
	 * @param array $beforeStats The schema cache statistics before the clear.
	 * @param array $afterStats  The schema cache statistics after the clear.
	 *
	 * @return array{service: string, cleared: mixed, before: array, after: array, success: bool}
	 */
	public function schemaClearReport(array $beforeStats, array $afterStats): array {
		// Stats arrays may contain 'entries' key even if not in type definition.
		$beforeEntries = $beforeStats['entries'] ?? 0;
		$afterEntries = $afterStats['entries'] ?? 0;

		return [
			'service' => 'schema',
			'cleared' => $beforeEntries - $afterEntries,
			'before' => $beforeStats,
			'after' => $afterStats,
			'success' => true,
		];
	}//end schemaClearReport()
}//end class
