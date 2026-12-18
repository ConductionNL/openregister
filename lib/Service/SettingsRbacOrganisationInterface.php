<?php

/**
 * SettingsRbacOrganisationInterface: the RBAC and organisation settings of SettingsService.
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
 * The RBAC and organisation sections, the default organisation and whether multitenancy is on.
 *
 * A role of {@see SettingsServiceInterface}, which extends it.
 */
interface SettingsRbacOrganisationInterface {

	/**
	 * Check if multi-tenancy is enabled
	 *
	 * @return bool True if enabled
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	public function isMultiTenancyEnabled(): bool;

	/**
	 * Get RBAC settings only
	 *
	 * @return array RBAC settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getRbacSettingsOnly(): array;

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
	 * Get default organisation UUID
	 *
	 * @return string|null Organisation UUID
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	public function getDefaultOrganisationUuid(): ?string;

	/**
	 * Set default organisation UUID
	 *
	 * @param string|null $uuid Organisation UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	public function setDefaultOrganisationUuid(?string $uuid): void;
}//end interface
