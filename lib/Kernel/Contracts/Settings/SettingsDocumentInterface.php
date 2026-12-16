<?php

/**
 * SettingsDocumentInterface: one role of AppSettingsInterface.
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
 * The whole settings document: read, update and rebase it, plus version info, statistics and the search backend.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface SettingsDocumentInterface {

	/**
	 * Get settings
	 *
	 * @return array Settings configuration
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getSettings(): array;

	/**
	 * Update settings
	 *
	 * @param array $data Settings data
	 *
	 * @return array Updated settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateSettings(array $data): array;

	/**
	 * Rebase configuration from source.
	 *
	 * Resets configuration to default or imports from source.
	 * This is typically used for configuration management.
	 *
	 * @param array $options Rebase options
	 *
	 * @return ((string|true)[][]|bool|int|string)[] Rebase result
	 *
	 * @psalm-return array{success: bool, error?: 'Rebase failed', message: string,
	 *     rebased?: array{cache?: array{success: true,
	 *     message: 'Cache cleared and ready for rebuild'}},
	 *     timestamp?: int<1, max>}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function rebase(array $options = []): array;

	/**
	 * Get version info only
	 *
	 * @return array Version information
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function getVersionInfoOnly(): array;

	/**
	 * Get statistics for the settings dashboard.
	 *
	 * This method provides counts and warnings for objects, logs, and other entities
	 * in the OpenRegister system. It uses optimized SQL queries to fetch all counts
	 * in a single database roundtrip for better performance.
	 *
	 * @return array<string, mixed> Statistics array with warnings and totals
	 *
	 * @psalm-return array{
	 *     timestamp: int,
	 *     date: string,
	 *     warnings: array{
	 *         objectsWithoutOwner: int,
	 *         objectsWithoutOrganisation: int,
	 *         auditTrailsWithoutExpiry: int,
	 *         searchTrailsWithoutExpiry: int,
	 *         expiredAuditTrails: int,
	 *         expiredSearchTrails: int,
	 *         expiredObjects: int
	 *     },
	 *     totals: array{
	 *         totalObjects: int,
	 *         totalAuditTrails: int,
	 *         totalSearchTrails: int,
	 *         totalConfigurations: int,
	 *         totalOrganisations: int,
	 *         totalRegisters: int,
	 *         totalSchemas: int,
	 *         totalSources: int,
	 *         totalWebhookLogs: int,
	 *         deletedObjects: int
	 *     },
	 *     cache?: array<string, mixed>,
	 *     system: array{
	 *         php_version: string,
	 *         memory_limit: string,
	 *         max_execution_time: string
	 *     }
	 * }
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function getStats(): array;

	/**
	 * Get search backend configuration
	 *
	 * @return array Search backend configuration
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getSearchBackendConfig(): array;
}//end interface
