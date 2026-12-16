<?php

/**
 * ConfiguredAppVersionsInterface: one role of ConfigurationServiceInterface.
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

/**
 * The configuration version recorded for an app: read and set it.
 *
 * A role of {@see \OCA\OpenRegister\Service\ConfigurationServiceInterface}, which extends it.
 */
interface ConfiguredAppVersionsInterface {

	/**
	 * Get the configured app version from appconfig
	 *
	 * This method retrieves the stored version of a given app from the appconfig,
	 * which is used to track which version of configuration was last imported.
	 *
	 * @param string $appId The app ID to get the version for.
	 *
	 * @return null|string The configured version or null if not set.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function getConfiguredAppVersion(string $appId): ?string;

	/**
	 * Set the configured app version in appconfig
	 *
	 * This method stores the version of a configuration that was imported,
	 * allowing version tracking and comparison for updates.
	 *
	 * @param string $appId The app ID to set the version for.
	 * @param string $version The version to store.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function setConfiguredAppVersion(string $appId, string $version): void;
}//end interface
