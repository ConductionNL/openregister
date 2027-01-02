<?php

/**
 * OpenRegister RemoteVersionCheck
 *
 * Checks, records and compares the remote version of a configuration.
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

use DateTime;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Checks a remote configuration's version, records it, and compares it
 * with the installed version; moved out of ConfigurationService.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
 */
final class RemoteVersionCheck {

	/**
	 * The comparison message when the remote version is no update, by version_compare(remote, local).
	 *
	 * @var array<int, string>
	 */
	private const NO_UPDATE_MESSAGES = [
		0 => 'Local version is up to date',
		-1 => 'Local version is newer than remote version',
	];

	/**
	 * Constructor.
	 *
	 * @param ConfigurationMapperInterface $configurationMapper The store of the checked version.
	 * @param LoggerInterface              $logger              The log.
	 * @param ContainerInterface           $container           Resolves the HTTP client and logger of the fetch handler.
	 */
	public function __construct(
		private readonly ConfigurationMapperInterface $configurationMapper,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Check a remote configuration's version and record it with the time it was checked.
	 *
	 * @param Configuration $configuration The configuration to check.
	 *
	 * @return string|null The remote version, or null if the check failed.
	 *
	 * @throws GuzzleException If the HTTP request fails.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function check(Configuration $configuration): ?string {
		$sourceUrl = $this->remoteSourceUrl(configuration: $configuration);
		if ($sourceUrl === null) {
			return null;
		}

		return $this->checkVersionAt(configuration: $configuration, sourceUrl: $sourceUrl);
	}//end check()

	/**
	 * Compare the local and remote version of a configuration.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return (bool|null|string)[]
	 *
	 * @phpstan-return array{
	 *     hasUpdate: bool,
	 *     localVersion: string|null,
	 *     remoteVersion: string|null,
	 *     lastChecked: string|null,
	 *     message: string
	 * }
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function compare(Configuration $configuration): array {
		$localVersion = $configuration->getLocalVersion();
		$remoteVersion = $configuration->getRemoteVersion();
		$lastCheckedFormatted = $configuration->getLastChecked()?->format('c');

		// The verdict overwrites hasUpdate and message in place, so the key order stays.
		$result = [
			'hasUpdate' => false,
			'localVersion' => $localVersion,
			'remoteVersion' => $remoteVersion,
			'lastChecked' => $lastCheckedFormatted,
			'message' => '',
		];

		return array_merge($result, $this->versionVerdict(localVersion: $localVersion, remoteVersion: $remoteVersion));
	}//end compare()

	/**
	 * Record the remote version found at a source URL; a failed request is logged and rethrown, anything else logged.
	 *
	 * @param Configuration $configuration The configuration to update.
	 * @param string        $sourceUrl     The configuration's source URL.
	 *
	 * @return string|null The remote version, or null when there is none or the check failed.
	 *
	 * @throws GuzzleException If the HTTP request fails.
	 */
	private function checkVersionAt(Configuration $configuration, string $sourceUrl): ?string {
		try {
			return $this->recordRemoteVersion(configuration: $configuration, sourceUrl: $sourceUrl);
		} catch (GuzzleException $e) {
			$message = "[ConfigurationService] Failed to check remote version for configuration {$configuration->getId()}: {$e->getMessage()}";
			$this->logger->error(message: $message, context: $this->logContext());
			throw $e;
		} catch (Exception $e) {
			$message = '[ConfigurationService] Unexpected error checking remote version: '.$e->getMessage();
			$this->logger->error(message: $message, context: $this->logContext());
			return null;
		}//end try
	}//end checkVersionAt()

	/**
	 * Fetch a configuration's remote version and record it, with the time it was checked.
	 *
	 * @param Configuration $configuration The configuration to update.
	 * @param string        $sourceUrl     The configuration's source URL.
	 *
	 * @return string|null The remote version, or null when the remote has none.
	 *
	 * @throws GuzzleException If the HTTP request fails.
	 * @throws Exception       If saving the configuration fails.
	 */
	private function recordRemoteVersion(Configuration $configuration, string $sourceUrl): ?string {
		$remoteVersion = $this->fetchRemoteVersion(sourceUrl: $sourceUrl);
		if ($remoteVersion === null) {
			return null;
		}

		$configuration->setRemoteVersion($remoteVersion);
		$configuration->setLastChecked(new DateTime());
		$this->configurationMapper->update($configuration);

		$configId = $configuration->getId();
		$this->logger->info(
			message: "[ConfigurationService] Checked remote version for configuration {$configId}: {$remoteVersion}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $remoteVersion;
	}//end recordRemoteVersion()

	/**
	 * The source URL of a remote configuration, or null (logged) when it has none to check.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return string|null The source URL.
	 */
	private function remoteSourceUrl(Configuration $configuration): ?string {
		if ($configuration->isRemoteSource() === false) {
			$message = '[ConfigurationService] Configuration is not from a remote source, skipping version check';
			$this->logger->info(message: $message, context: $this->logContext());
			return null;
		}

		$sourceUrl = $configuration->getSourceUrl();
		if (empty($sourceUrl) === true) {
			$message = '[ConfigurationService] Configuration has no source URL, cannot check remote version';
			$this->logger->warning(message: $message, context: $this->logContext());
			return null;
		}

		return $sourceUrl;
	}//end remoteSourceUrl()

	/**
	 * Fetch a remote configuration and read its version: `version`, else `info.version`.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return mixed The version, or null (logged) when the fetch failed or there is none.
	 */
	private function fetchRemoteVersion(string $sourceUrl): mixed {
		$remoteData = $this->fetchRemoteData(sourceUrl: $sourceUrl);
		if ($remoteData === null) {
			return null;
		}

		$remoteVersion = $this->versionOf(document: $remoteData);
		if ($remoteVersion === null) {
			$this->logger->warning(message: '[ConfigurationService] Remote configuration does not contain a version field', context: $this->logContext());
		}

		return $remoteVersion;
	}//end fetchRemoteVersion()

	/**
	 * Fetch a remote configuration document, or null (logged) when the fetch failed.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return array|null The document.
	 */
	private function fetchRemoteData(string $sourceUrl): ?array {
		$remoteData = $this->fetchHandler()->getJSONfromURL($sourceUrl);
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
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	public function versionOf(array $document): mixed {
		return $document['version'] ?? $document['info']['version'] ?? null;
	}//end versionOf()

	/**
	 * Whether a remote version is an update over a local one, and the message saying so.
	 *
	 * @param string|null $localVersion  The installed version, null when unknown.
	 * @param string|null $remoteVersion The remote version, null when not checked yet.
	 *
	 * @return array{hasUpdate: bool, message: string} The verdict.
	 */
	private function versionVerdict(string|null $localVersion, string|null $remoteVersion): array {
		if ($localVersion === null) {
			return ['hasUpdate' => false, 'message' => 'No local version information available'];
		}

		if ($remoteVersion === null) {
			return ['hasUpdate' => false, 'message' => 'No remote version information available. Check remote version first.'];
		}

		$comparison = version_compare($remoteVersion, $localVersion);
		if ($comparison > 0) {
			return ['hasUpdate' => true, 'message' => "Update available: {$localVersion} → {$remoteVersion}"];
		}

		return ['hasUpdate' => false, 'message' => self::NO_UPDATE_MESSAGES[$comparison]];
	}//end versionVerdict()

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

	/**
	 * The fetch handler, built the way ConfigurationService builds it (it is not a container service).
	 *
	 * @return FetchHandler The handler.
	 */
	private function fetchHandler(): FetchHandler {
		return new FetchHandler(
			client: $this->container->get(Client::class),
			logger: $this->container->get(LoggerInterface::class)
		);
	}//end fetchHandler()
}//end class
