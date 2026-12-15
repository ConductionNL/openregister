<?php

/**
 * SettingsSystemInfoInterface: the system information of SettingsService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Version, database and PostgreSQL extension information, statistics and display helpers.
 *
 * A role of {@see SettingsServiceInterface}, which extends it.
 */
interface SettingsSystemInfoInterface {

	/**
	 * Get version info only
	 *
	 * @return array Version information
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function getVersionInfoOnly(): array;

	/**
	 * Get cached database information
	 *
	 * Returns the cached database info including type, version, and extensions.
	 * Returns null if no cached data is available.
	 *
	 * @return array|null Database information or null if not cached
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function getDatabaseInfo(): ?array;

	/**
	 * Check if a specific PostgreSQL extension is installed
	 *
	 * @param string $extensionName The name of the extension to check (e.g., 'vector', 'pg_trgm')
	 *
	 * @return bool True if the extension is installed, false otherwise
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function hasPostgresExtension(string $extensionName): bool;

	/**
	 * Get list of installed PostgreSQL extensions
	 *
	 * @return array List of extension names, empty array if not PostgreSQL or no extensions
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	public function getPostgresExtensions(): array;

	/**
	 * Format bytes into human readable format
	 *
	 * @param int $bytes Number of bytes.
	 * @param int $precision Decimal precision.
	 *
	 * @return string Formatted string.
	 *
	 * @spec exclude Pure byte-to-human-readable formatting helper; no orchestration or persisted state.
	 */
	public function formatBytes(int $bytes, int $precision = 2): string;

	/**
	 * Convert memory limit string to bytes.
	 *
	 * @param string $memoryLimit Memory limit string (e.g., '128M', '1G').
	 *
	 * @return int Memory limit in bytes.
	 *
	 * @spec exclude Pure memory-limit-string-to-bytes parsing helper; no orchestration or persisted state.
	 */
	public function convertToBytes(string $memoryLimit): int;

	/**
	 * Mask sensitive token for display.
	 *
	 * Shows first 4 and last 4 characters, masks the middle.
	 *
	 * @param string $token The token to mask.
	 *
	 * @return string The masked token.
	 *
	 * @spec exclude Pure display helper masking the middle of a token; no orchestration or persisted state.
	 */
	public function maskToken(string $token): string;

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
}//end interface
