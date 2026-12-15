<?php

/**
 * SettingsLlmAndFilesInterface: the LLM, file and search backend settings of SettingsService.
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
 * The LLM, file and search backend sections, and the anonymiser password.
 *
 * A role of {@see SettingsServiceInterface}, which extends it.
 */
interface SettingsLlmAndFilesInterface {

	/**
	 * Get search backend configuration
	 *
	 * @return array Search backend configuration
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getSearchBackendConfig(): array;

	/**
	 * Get LLM settings only
	 *
	 * @return array LLM settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getLLMSettingsOnly(): array;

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
	 * Get file settings only
	 *
	 * @return array File settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	public function getFileSettingsOnly(): array;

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
	 * The stored OpenAnonymiser password, for the outgoing request only.
	 *
	 * @return string The password, or an empty string when none is set.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function getOpenAnonymiserPassword(): string;
}//end interface
