<?php

/**
 * ConfigurationRemoteInterface: one role of ConfigurationServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCA\OpenRegister\Db\Configuration;
use OCP\AppFramework\Http\JSONResponse;

/**
 * A configuration's remote source: its version, the comparison with the local one, the fetched content and a preview of the changes.
 *
 * A role of {@see \OCA\OpenRegister\Service\ConfigurationServiceInterface}, which extends it.
 */
interface ConfigurationRemoteInterface {

	/**
	 * Check the remote version of a configuration
	 *
	 * Fetches the configuration from the source URL and extracts its version.
	 * Updates the configuration entity with the remote version and last checked timestamp.
	 *
	 * @param Configuration $configuration The configuration to check
	 *
	 * @return string|null The remote version, or null if check failed
	 * @throws \GuzzleHttp\Exception\GuzzleException If HTTP request fails
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Version check has multiple error and validation conditions
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function checkRemoteVersion(Configuration $configuration): ?string;

	/**
	 * Compare versions and get update status
	 *
	 * Returns detailed information about version comparison including
	 * whether an update is available and what the versions are.
	 *
	 * @param Configuration $configuration The configuration to compare versions for
	 *
	 * @return (bool|null|string)[]
	 *
	 * @phpstan-return array{
	 *     hasUpdate: bool,
	 *     localVersion: string|null,
	 *     remoteVersion: string|null,
	 *     lastChecked: string|null,
	 *     message: string
	 * }
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Version comparison has multiple null and comparison checks
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function compareVersions(Configuration $configuration): array;

	/**
	 * Fetch remote configuration data.
	 *
	 * Downloads the configuration file from the source URL and returns
	 * the parsed data as an array. Delegates to FetchHandler for actual fetching.
	 *
	 * @param Configuration $configuration The configuration to fetch.
	 *
	 * @return JSONResponse|array The fetched configuration data or error response.
	 *
	 * @throws \GuzzleHttp\Exception\GuzzleException If HTTP request fails.
	 *
	 * @psalm-return JSONResponse<400|500, array{error: string, 'Content-Type'?: string}, array<never, never>>|array
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function fetchRemoteConfiguration(Configuration $configuration): array|JSONResponse;

	/**
	 * Preview configuration changes before importing
	 *
	 * Compares the remote configuration with local entities and returns
	 * a detailed list of changes that would be applied, organized by entity type.
	 * Each change includes the action (create/update/skip), current state,
	 * and proposed state.
	 *
	 * @param Configuration $configuration The configuration to preview
	 *
	 * @throws \GuzzleHttp\Exception\GuzzleException If fetching remote configuration fails
	 *
	 * @return array|JSONResponse Preview data with registers, schemas, objects, endpoints, and metadata.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function previewConfigurationChanges(Configuration $configuration): array|JSONResponse;
}//end interface
