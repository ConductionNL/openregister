<?php

/**
 * SettingsObjectLifecycleInterface: the object, retention and archival settings of SettingsService.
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
 * The object, retention and archival sections, read and updated.
 *
 * A role of {@see SettingsServiceInterface}, which extends it.
 */
interface SettingsObjectLifecycleInterface {

	/**
	 * Get object settings only
	 *
	 * @return array Object settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getObjectSettingsOnly(): array;

	/**
	 * Update object settings only
	 *
	 * @param array $data Object settings data
	 *
	 * @return array Updated object settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateObjectSettingsOnly(array $data): array;

	/**
	 * Get retention settings only
	 *
	 * @return array Retention settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getRetentionSettingsOnly(): array;

	/**
	 * Update retention settings only
	 *
	 * @param array $data Retention settings data
	 *
	 * @return array Updated retention settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateRetentionSettingsOnly(array $data): array;

	/**
	 * Get archival settings only
	 *
	 * @return array Archival settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getArchivalSettingsOnly(): array;

	/**
	 * Update archival settings only
	 *
	 * @param array $data Archival settings data
	 *
	 * @return array Updated archival settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateArchivalSettingsOnly(array $data): array;
}//end interface
