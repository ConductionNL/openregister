<?php

/**
 * SettingsSectionWriterInterface: one role of AppSettingsInterface.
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
 * Update one section of the settings: archival, files, LLM, multitenancy, objects, organisation, RBAC or retention.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface SettingsSectionWriterInterface {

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

	/**
	 * Update file settings only
	 *
	 * @param array $data File settings data
	 *
	 * @return array Updated file settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateFileSettingsOnly(array $data): array;

	/**
	 * Update LLM settings only
	 *
	 * @param array $data LLM settings data
	 *
	 * @return array Updated LLM settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateLLMSettingsOnly(array $data): array;

	/**
	 * Update multitenancy settings only
	 *
	 * @param array $data Multitenancy settings data
	 *
	 * @return array Updated multitenancy settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateMultitenancySettingsOnly(array $data): array;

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
	 * Update organisation settings only
	 *
	 * @param array $data Organisation settings data
	 *
	 * @return (mixed|null|true)[][] Updated organisation settings
	 *
	 * @psalm-return array{organisation: array{default_organisation: mixed|null,
	 *               auto_create_default_organisation: mixed|true}}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateOrganisationSettingsOnly(array $data): array;

	/**
	 * Update RBAC settings only
	 *
	 * @param array $data RBAC settings data
	 *
	 * @return array Updated RBAC settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function updateRbacSettingsOnly(array $data): array;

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
}//end interface
