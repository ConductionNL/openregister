<?php

/**
 * Finds the Configuration an app import updates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use Psr\Log\LoggerInterface;

/**
 * Looks up the stored Configuration of an app import.
 *
 * The one with the import's `sourceUrl` wins; otherwise the app's first
 * stored configuration. Both lookups ignore the caller's organisation. A
 * failed lookup counts as none found, so the import creates one.
 *
 * Moved out of ImportHandler unchanged, log lines included.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class StoredAppConfiguration
{

	/**
	 * Constructor.
	 *
	 * @param ConfigurationMapperInterface $configurationMapper Finds stored configurations.
	 * @param LoggerInterface              $logger              The logger.
	 */
	public function __construct(
		private readonly ConfigurationMapperInterface $configurationMapper,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Find the Configuration an app import updates: by its `sourceUrl`
	 * first, which is unique, then by the app id.
	 *
	 * @param AppImport $import The app import.
	 *
	 * @return Configuration|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findAppConfiguration(AppImport $import): ?Configuration {
		$sourceUrl = ($import->extension()['sourceUrl'] ?? null);
		if ($sourceUrl !== null) {
			$configuration = $this->findConfigurationBySourceUrl(sourceUrl: $sourceUrl);
			if ($configuration !== null) {
				return $configuration;
			}
		}

		return $this->findAppConfigurationByApp(import: $import);
	}//end findAppConfiguration()

	/**
	 * Find the most recent Configuration of the importing app.
	 *
	 * An up-to-date version is only logged: the import still runs, because
	 * importFromJson() skips unchanged schemas and registers but may still
	 * import seed data.
	 *
	 * @param AppImport $import The app import.
	 *
	 * @return Configuration|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findAppConfigurationByApp(AppImport $import): ?Configuration {
		$configurations = $this->storedAppConfigurations(appId: $import->appId);
		if (count($configurations) === 0) {
			return null;
		}

		$configuration = $configurations[0];
		$this->logFoundAppConfiguration(import: $import, configuration: $configuration);

		return $configuration;
	}//end findAppConfigurationByApp()

	/**
	 * The Configuration imported from this source URL, or null when there is none.
	 *
	 * @param mixed $sourceUrl The `sourceUrl` of the app's configuration extension.
	 *
	 * @return Configuration|null
	 */
	private function findConfigurationBySourceUrl(mixed $sourceUrl): ?Configuration {
		try {
			$configuration = $this->configurationMapper->findBySourceUrl($sourceUrl, systemLookup: true);
			if ($configuration !== null) {
				$this->logFoundBySourceUrl(configuration: $configuration, sourceUrl: $sourceUrl);
			}

			return $configuration;
		} catch (Exception $e) {
			$this->logNoneBySourceUrl(sourceUrl: $sourceUrl, failure: $e);
			return null;
		}
	}//end findConfigurationBySourceUrl()

	/**
	 * Log that no Configuration was found by its source URL.
	 *
	 * @param mixed     $sourceUrl The source URL looked up.
	 * @param Exception $failure   What the lookup threw.
	 *
	 * @return void
	 */
	private function logNoneBySourceUrl(mixed $sourceUrl, Exception $failure): void {
		$this->logger->debug(
			message: '[ImportHandler] No configuration found by source URL',
			context: ['sourceUrl' => $sourceUrl, 'exception' => $failure->getMessage()]
		);
	}//end logNoneBySourceUrl()

	/**
	 * Log the Configuration an app import found by its source URL.
	 *
	 * @param Configuration $configuration The configuration found.
	 * @param mixed         $sourceUrl     The source URL it was found by.
	 *
	 * @return void
	 */
	private function logFoundBySourceUrl(Configuration $configuration, mixed $sourceUrl): void {
		$this->logger->debug(
			message: '[ImportHandler] Found existing configuration by sourceUrl',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'sourceUrl' => $sourceUrl,
				'configurationId' => $configuration->getId(),
				'currentVersion' => $configuration->getVersion(),
			]
		);
	}//end logFoundBySourceUrl()

	/**
	 * The configurations stored for an app; a failing lookup is logged and gives none.
	 *
	 * @param string $appId The app id.
	 *
	 * @return array The stored configurations.
	 */
	private function storedAppConfigurations(string $appId): array {
		try {
			return $this->configurationMapper->findByApp($appId, systemLookup: true);
		} catch (Exception $e) {
			$this->logger->debug(
				message: "[ImportHandler] No existing configuration found for app {$appId}, will create new one",
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end storedAppConfigurations()

	/**
	 * Log the configuration found for an app, and whether its version is already up to date.
	 *
	 * @param AppImport     $import        The app import.
	 * @param Configuration $configuration The configuration found.
	 *
	 * @return void
	 */
	private function logFoundAppConfiguration(AppImport $import, Configuration $configuration): void {
		$this->logger->debug(
			message: "[ImportHandler] Found existing configuration for app {$import->appId}",
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'configurationId' => $configuration->getId(),
				'currentVersion' => $configuration->getVersion(),
			]
		);

		$this->logUpToDateAppConfiguration(import: $import, configuration: $configuration);
	}//end logFoundAppConfiguration()

	/**
	 * Log that a found configuration is up to date, unless the import is forced or newer.
	 *
	 * @param AppImport     $import        The app import.
	 * @param Configuration $configuration The configuration found.
	 *
	 * @return void
	 */
	private function logUpToDateAppConfiguration(AppImport $import, Configuration $configuration): void {
		$existingVersion = $configuration->getVersion() ?? '0.0.0';
		if ($import->force === false && version_compare($import->version, $existingVersion, '<=') === true) {
			$this->logger->debug(
				message: "[ImportHandler] Config version ({$existingVersion}) up-to-date, checking seedData",
				context: ['file' => __FILE__, 'line' => __LINE__, 'app' => $import->appId, 'force' => $import->force]
			);
		}
	}//end logUpToDateAppConfiguration()
}//end class
