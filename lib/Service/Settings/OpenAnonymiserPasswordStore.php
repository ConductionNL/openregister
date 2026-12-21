<?php

/**
 * OpenRegister OpenAnonymiser password store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;

/**
 * Writes the OpenAnonymiser password a file settings save carries, as a
 * sensitive app config value of its own (never inside the settings JSON).
 *
 * @spec exclude credential plumbing for the external OpenAnonymiser transport
 */
final class OpenAnonymiserPasswordStore
{

	/**
	 * Build the store.
	 *
	 * @param IAppConfig $appConfig The app config the password lives in.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Store or clear the OpenAnonymiser password from a settings write.
	 *
	 * A write that does not carry the key leaves the stored password alone,
	 * so the settings screen can save its other fields without knowing it.
	 * An empty string clears it.
	 *
	 * @param array $fileData The settings being written.
	 *
	 * @return void
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function store(array $fileData): void {
		if (array_key_exists(FileSettingsHandler::OPENANONYMISER_CREDENTIAL_FIELD, $fileData) === false
			|| is_string($fileData[FileSettingsHandler::OPENANONYMISER_CREDENTIAL_FIELD]) === false
		) {
			return;
		}

		$this->write(password: $fileData[FileSettingsHandler::OPENANONYMISER_CREDENTIAL_FIELD]);
	}//end store()

	/**
	 * Store the OpenAnonymiser password as a sensitive value, or delete it when blank.
	 *
	 * @param string $password The submitted password; '' clears the stored one.
	 *
	 * @return void
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	private function write(string $password): void {
		if ($password === '') {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, FileSettingsHandler::OPENANONYMISER_CREDENTIAL_FIELD);
			return;
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			FileSettingsHandler::OPENANONYMISER_CREDENTIAL_FIELD,
			$password,
			sensitive: true
		);
	}//end write()
}//end class
