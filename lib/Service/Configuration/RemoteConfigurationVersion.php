<?php

/**
 * OpenRegister remote configuration version
 *
 * Reads the version of a remote configuration document: where it lives, fetching it, and its `version` field.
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

use OCA\OpenRegister\Db\Configuration;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * The remote side of a configuration's version check.
 */
final class RemoteConfigurationVersion {
	/**
	 * Logged when a configuration is not from a remote source.
	 *
	 * @var string
	 */
	private const NOT_REMOTE = '[ConfigurationService] Configuration is not from a remote source, skipping version check';

	/**
	 * Logged when a remote configuration has no source URL.
	 *
	 * @var string
	 */
	private const NO_SOURCE_URL = '[ConfigurationService] Configuration has no source URL, cannot check remote version';

	/**
	 * Constructor.
	 *
	 * @param FetchHandler $fetch Fetches the remote document.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FetchHandler $fetch,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The source URL of a remote configuration, or null (logged) when it has none to check.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return string|null The source URL.
	 */
	public function sourceUrl(Configuration $configuration): ?string {
		if ($configuration->isRemoteSource() === false) {
			$this->logger->info(message: self::NOT_REMOTE, context: $this->logContext());
			return null;
		}

		$sourceUrl = $configuration->getSourceUrl();
		if (empty($sourceUrl) === true) {
			$this->logger->warning(message: self::NO_SOURCE_URL, context: $this->logContext());
			return null;
		}

		return $sourceUrl;
	}//end sourceUrl()

	/**
	 * Fetch a remote configuration and read its version: `version`, else `info.version`.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return mixed The version, or null (logged) when the fetch failed or there is none.
	 */
	public function fetch(string $sourceUrl): mixed {
		$remoteData = $this->fetchRemoteData(sourceUrl: $sourceUrl);
		if ($remoteData === null) {
			return null;
		}

		$remoteVersion = $this->versionOf(document: $remoteData);
		if ($remoteVersion === null) {
			$this->logger->warning(message: '[ConfigurationService] Remote configuration does not contain a version field', context: $this->logContext());
		}

		return $remoteVersion;
	}//end fetch()

	/**
	 * Fetch a remote configuration document, or null (logged) when the fetch failed.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return array|null The document.
	 */
	private function fetchRemoteData(string $sourceUrl): ?array {
		$remoteData = $this->fetch->getJSONfromURL($sourceUrl);
		if ($remoteData instanceof JSONResponse) {
			$this->logger->error(
				message: '[ConfigurationService] Failed to fetch remote configuration',
				context: $this->logContext(extra: ['error' => $remoteData->getData()])
			);
			return null;
		}

		return $remoteData;
	}//end fetchRemoteData()

	/**
	 * A configuration document's version: `version`, else `info.version`, else null.
	 *
	 * @param array $document The configuration document.
	 *
	 * @return mixed The version.
	 */
	public function versionOf(array $document): mixed {
		return $document['version'] ?? $document['info']['version'] ?? null;
	}//end versionOf()

	/**
	 * The context every log line of this service carries: this file and line, then the given values.
	 *
	 * @param array<string, mixed> $extra The values to add.
	 *
	 * @return array<string, mixed>
	 */
	private function logContext(array $extra=[]): array {
		return (['file' => __FILE__, 'line' => __LINE__] + $extra);
	}//end logContext()
}//end class
