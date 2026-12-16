<?php

/**
 * SettingsSectionReaderInterface: one role of AppSettingsInterface.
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
 * Read one section of the settings: archival, files, LLM, multitenancy, objects, organisation, RBAC or retention.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface SettingsSectionReaderInterface {

	/**
	 * Get archival settings only
	 *
	 * @return array Archival settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getArchivalSettingsOnly(): array;

	/**
	 * Get file settings only
	 *
	 * @return array File settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getFileSettingsOnly(): array;

	/**
	 * Get LLM settings only
	 *
	 * @return array LLM settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getLLMSettingsOnly(): array;

	/**
	 * Get multitenancy settings only
	 *
	 * @return array[] Multitenancy settings
	 *
	 * @psalm-return array{multitenancy: array{enabled: false|mixed,
	 *     defaultUserTenant: ''|mixed, defaultObjectTenant: ''|mixed,
	 *     adminOverride: mixed|true}, availableTenants: array}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getMultitenancySettingsOnly(): array;

	/**
	 * Get object settings only
	 *
	 * @return array Object settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getObjectSettingsOnly(): array;

	/**
	 * Get organisation settings only
	 *
	 * @return (mixed|null|true)[][] Organisation settings
	 *
	 * @psalm-return array{organisation: array{default_organisation: mixed|null,
	 *               auto_create_default_organisation: mixed|true}}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getOrganisationSettingsOnly(): array;

	/**
	 * Get RBAC settings only
	 *
	 * @return array RBAC settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getRbacSettingsOnly(): array;

	/**
	 * Get retention settings only
	 *
	 * @return array Retention settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getRetentionSettingsOnly(): array;
}//end interface
