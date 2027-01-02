<?php

/**
 * OpenRegister ConfiguredAppVersion
 *
 * Reads and stores the configured version of an app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The configured version of an app: its most recent configuration's
 * version, else the legacy `<appId>_config_version` app config key;
 * moved out of ConfigurationService. Failures are logged, never thrown.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
 */
final class ConfiguredAppVersion {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationMapperInterface $configurationMapper The app's configurations.
	 * @param IAppConfig                   $appConfig           The legacy version key.
	 * @param LoggerInterface              $logger              The log.
	 */
	public function __construct(
		private readonly ConfigurationMapperInterface $configurationMapper,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The configured version of an app, or null when there is none or reading it failed.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function get(string $appId): ?string {
		try {
			return ($this->versionFromConfiguration(appId: $appId) ?? $this->legacyConfiguredVersion(appId: $appId));
		} catch (Exception $e) {
			// Log error and return null.
			$this->logger->error(
				message: '[ConfigurationService] Failed to get configured app version',
				context: $this->logContext(extra: ['appId' => $appId, 'error' => $e->getMessage()])
			);

			return null;
		}//end try
	}//end get()

	/**
	 * Store an app's configured version; a failure is logged, not thrown.
	 *
	 * @param string $appId   The app ID.
	 * @param string $version The version.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function set(string $appId, string $version): void {
		try {
			$this->storeConfiguredAppVersion(appId: $appId, version: $version);
		} catch (Exception $e) {
			// Log error but don't throw - version tracking is not critical.
			$this->logger->error(
				message: '[ConfigurationService] Failed to set configured app version',
				context: $this->logContext(extra: ['appId' => $appId, 'version' => $version, 'error' => $e->getMessage()])
			);
		}
	}//end set()

	/**
	 * The version of the app's first (most recent) configuration.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the app has no configuration or it carries none.
	 */
	private function versionFromConfiguration(string $appId): ?string {
		$configurations = $this->configurationMapper->findByApp($appId);
		if (count($configurations) === 0) {
			return null;
		}

		$version = $configurations[0]->getVersion();
		if ($version === null || $version === '') {
			return null;
		}

		return $version;
	}//end versionFromConfiguration()

	/**
	 * The version stored under the legacy `<appId>_config_version` app config key.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the key is empty or unset.
	 */
	private function legacyConfiguredVersion(string $appId): ?string {
		$version = $this->appConfig->getValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			default: ''
		);
		if ($version === '') {
			return null;
		}

		return $version;
	}//end legacyConfiguredVersion()

	/**
	 * Store an app's configured version under its `<appId>_config_version` app config key, and log it.
	 *
	 * @param string $appId   The app ID.
	 * @param string $version The version to store.
	 *
	 * @return void
	 */
	private function storeConfiguredAppVersion(string $appId, string $version): void {
		$this->appConfig->setValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			value: $version
		);

		$this->logger->info(
			message: '[ConfigurationService] Configured app version updated',
			context: $this->logContext(extra: ['appId' => $appId, 'version' => $version])
		);
	}//end storeConfiguredAppVersion()

	/**
	 * The context every log line carries: this file and line, then the given values.
	 *
	 * @param array<string, mixed> $extra The values to add.
	 *
	 * @return array<string, mixed>
	 */
	private function logContext(array $extra=[]): array {
		return (['file' => __FILE__, 'line' => __LINE__] + $extra);
	}//end logContext()
}//end class
