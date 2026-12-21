<?php

/**
 * OpenRegister configured app versions
 *
 * Reads and stores the configuration version an app was last imported at.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCP\IAppConfig;

/**
 * The configured version of an app: its configuration's, else the legacy app config key.
 */
final class ConfiguredAppVersions {
	/**
	 * Constructor.
	 *
	 * @param ConfigurationMapperInterface $mapper Finds an app's configurations.
	 * @param IAppConfig $appConfig The legacy `<appId>_config_version` key.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConfigurationMapperInterface $mapper,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The version an app's configuration was last imported at: its first configuration's, else the legacy app config key.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when neither carries one.
	 */
	public function get(string $appId): ?string {
		return ($this->fromConfiguration(appId: $appId) ?? $this->legacy(appId: $appId));
	}//end get()

	/**
	 * The version of the app's first (most recent) configuration.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the app has no configuration or it carries none.
	 */
	private function fromConfiguration(string $appId): ?string {
		$configurations = $this->mapper->findByApp($appId);
		if (count($configurations) === 0) {
			return null;
		}

		$version = $configurations[0]->getVersion();
		if ($version === null || $version === '') {
			return null;
		}

		return $version;
	}//end fromConfiguration()

	/**
	 * The version stored under the legacy `<appId>_config_version` app config key.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the key is empty or unset.
	 */
	private function legacy(string $appId): ?string {
		$version = $this->appConfig->getValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			default: ''
		);
		if ($version === '') {
			return null;
		}

		return $version;
	}//end legacy()

	/**
	 * Store an app's configured version under its `<appId>_config_version` app config key.
	 *
	 * @param string $appId   The app ID.
	 * @param string $version The version to store.
	 *
	 * @return void
	 */
	public function store(string $appId, string $version): void {
		$this->appConfig->setValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			value: $version
		);
	}//end store()
}//end class
