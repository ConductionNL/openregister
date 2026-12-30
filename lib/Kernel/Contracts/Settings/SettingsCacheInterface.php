<?php

/**
 * SettingsCacheInterface: one role of AppSettingsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Settings;

/**
 * The caches behind the settings page: clear them, read their statistics, warm up the names cache.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface SettingsCacheInterface {

	/**
	 * Clear cache
	 *
	 * @param string|null $cacheType Type of cache to clear
	 *
	 * @return array Clear cache result
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	public function clearCache(?string $cacheType = null): array;

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	public function getCacheStats(): array;

	/**
	 * Warmup names cache
	 *
	 * @return array Warmup result
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	public function warmupNamesCache(): array;
}//end interface
