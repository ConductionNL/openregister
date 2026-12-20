<?php

/**
 * OpenRegister cache clear reports
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use Exception;

/**
 * The report a cache clear answers the settings page
 * with: what each cache held before and after, and what failed. Split out of
 * CacheSettingsHandler.
 *
 * @spec openspec/specs/settings-management/spec.md
 */
final class CacheClearReports {
	/**
	 * The report of an object cache clear, from the statistics either side of it.
	 *
	 * @param array $beforeStats The object cache statistics before the clear.
	 * @param array $afterStats  The object cache statistics after the clear.
	 *
	 * @return array{service: string, cleared: int, before: array, after: array, success: bool}
	 */
	public function objectClearReport(array $beforeStats, array $afterStats): array {
		// CacheHandler::getStats() reports cache_size, query_cache_size and
		// name_cache_size, and never an `entries` key. Reading `entries`
		// produced two "Undefined array key" warnings per call and a cleared
		// count of 0 - 0, so the admin action always reported clearing
		// nothing. clearCache() empties all three in-memory caches, so all
		// three are what it cleared.
		return [
			'service' => 'object',
			'cleared' => ($this->countCacheEntries(stats: $beforeStats) - $this->countCacheEntries(stats: $afterStats)),
			'before' => $beforeStats,
			'after' => $afterStats,
			'success' => true,
		];
	}//end objectClearReport()

	/**
	 * Total in-memory entries a CacheHandler stats payload reports.
	 *
	 * @param array $stats A {@see \OCA\OpenRegister\Service\Object\CacheHandler::getStats()} payload.
	 *
	 * @return int The object, query and name cache sizes added together.
	 *
	 * @spec exclude Arithmetic over a stats payload; the behaviour it feeds is covered by clearObjectCache().
	 */
	private function countCacheEntries(array $stats): int {
		return ((int)($stats['cache_size'] ?? 0)
			+ (int)($stats['query_cache_size'] ?? 0)
			+ (int)($stats['name_cache_size'] ?? 0));
	}//end countCacheEntries()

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

	/**
	 * The result of a cache clear that failed.
	 *
	 * @param string    $service The cache that was being cleared.
	 * @param Exception $error   Why it failed.
	 *
	 * @return array{service: T, cleared: 0, success: false, error: string}
	 *
	 * @template T of string
	 * @phpstan-param T $service
	 */
	public function clearFailed(string $service, Exception $error): array {
		return [
			'service' => $service,
			'cleared' => 0,
			'success' => false,
			'error' => $error->getMessage(),
		];
	}//end clearFailed()

	/**
	 * The facet cache statistics in the shape the cache API has always returned.
	 *
	 * Facet results live only in the distributed facet caches, which keep no
	 * count; the persistent facet table was never written, so its figures are
	 * zero by construction.
	 *
	 * @return array{total_entries: int, by_type: array<string, int>, memory_cache_size: int,
	 *     cache_table: string, query_time: string, timestamp: int}
	 */
	public function emptyFacetStatistics(): array {
		$startTime = microtime(true);

		return [
			'total_entries' => 0,
			'by_type' => [],
			'memory_cache_size' => 0,
			'cache_table' => 'openregister_schema_facet_cache',
			'query_time' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			'timestamp' => time(),
		];
	}//end emptyFacetStatistics()
}//end class
