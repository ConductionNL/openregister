<?php

/**
 * File Settings Store
 *
 * The app config keys the file settings are kept under.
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
 *
 * @spec exclude credential plumbing for the external OpenAnonymiser transport
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;

/**
 * Reads and writes the file settings JSON and the OpenAnonymiser password in app config.
 *
 * The password lives under its own sensitive key, never inside the settings JSON, so a
 * settings read can say whether one is set without ever returning it.
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
 */
class FileSettingsStore {
	/**
	 * The app config key the file settings JSON is stored under.
	 */
	public const SETTINGS_KEY = 'fileManagement';

	/**
	 * The app config key the OpenAnonymiser password is stored under.
	 */
	public const PASSWORD_KEY = 'openAnonymiserPassword';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration the settings are kept in.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The file settings JSON as stored.
	 *
	 * @return string The JSON, or an empty string when nothing is stored.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function raw(): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, self::SETTINGS_KEY, '');
	}//end raw()

	/**
	 * The stored file settings, decoded.
	 *
	 * @return array<string, mixed> Empty when none are stored or the JSON is not an object.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function stored(): array {
		$settings = json_decode($this->raw(), true);
		if (is_array($settings) === false) {
			return [];
		}

		return $settings;
	}//end stored()

	/**
	 * Store the file settings as JSON.
	 *
	 * @param array<string, mixed> $settings The settings to store.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 */
	public function save(array $settings): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::SETTINGS_KEY, json_encode($settings));
	}//end save()

	/**
	 * The stored OpenAnonymiser password, for the outgoing request only.
	 *
	 * Never return this from a settings endpoint and never log it.
	 *
	 * @return string The password, or an empty string when none is set.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function password(): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, self::PASSWORD_KEY, '');
	}//end password()

	/**
	 * Whether an OpenAnonymiser password is stored.
	 *
	 * @return bool True when a non-empty password is stored.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function hasPassword(): bool {
		return $this->password() !== '';
	}//end hasPassword()

	/**
	 * Store or clear the OpenAnonymiser password from a settings write.
	 *
	 * A write that does not carry the key as a string leaves the stored password
	 * alone, so the settings screen can save its other fields without knowing it.
	 * An empty string clears it.
	 *
	 * @param array<string, mixed> $fileData The settings being written.
	 *
	 * @return void
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	public function storePassword(array $fileData): void {
		$password = ($fileData[self::PASSWORD_KEY] ?? null);
		if (is_string($password) === false) {
			return;
		}

		if ($password === '') {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, self::PASSWORD_KEY);
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::PASSWORD_KEY, $password, sensitive: true);
	}//end storePassword()
}//end class
