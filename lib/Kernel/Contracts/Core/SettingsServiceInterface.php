<?php

/**
 * SettingsServiceInterface: the public surface of SettingsService, for callers to type against.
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Settings\DeckDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsCacheInterface;
use OCA\OpenRegister\Service\SettingsLlmAndFilesInterface;
use OCA\OpenRegister\Service\SettingsMultitenancyInterface;
use OCA\OpenRegister\Service\SettingsObjectLifecycleInterface;
use OCA\OpenRegister\Service\SettingsRbacOrganisationInterface;
use OCA\OpenRegister\Service\SettingsSystemInfoInterface;
use OCA\OpenRegister\Service\SettingsValidationInterface;

/**
 * Every public method of SettingsService. Callers depend on this interface, not on the class.
 */
interface SettingsServiceInterface extends
	FileSettingsReaderInterface, SettingsLlmAndFilesInterface, SettingsObjectLifecycleInterface,
	SettingsCacheInterface, SettingsRbacOrganisationInterface, SettingsMultitenancyInterface,
	SettingsSystemInfoInterface, SettingsValidationInterface, DeckDefaultsInterface
{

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

}//end interface
