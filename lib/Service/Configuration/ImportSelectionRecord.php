<?php

/**
 * OpenRegister ImportSelectionRecord
 *
 * Records what an import of a configuration, whole or a selection, brought in.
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

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCP\AppFramework\Db\Entity;
use Psr\Log\LoggerInterface;

/**
 * The part of a remote document a selection names, and the record of what
 * its import brought in: the tracked ids, the local version and the log
 * line; moved out of ConfigurationService.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
 */
final class ImportSelectionRecord {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationMapperInterface $configurationMapper The store of the tracked ids.
	 * @param LoggerInterface              $logger              The log.
	 * @param RemoteVersionCheck           $remoteVersions      Reads a document's version.
	 */
	public function __construct(
		private readonly ConfigurationMapperInterface $configurationMapper,
		private readonly LoggerInterface $logger,
		private readonly RemoteVersionCheck $remoteVersions,
	) {
	}//end __construct()

	/**
	 * Record the remote document's version as the configuration's local version, when it names one.
	 *
	 * @param Configuration $configuration Configuration that was imported
	 * @param array         $remoteData    The remote document the import read
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function storeRemoteVersion(Configuration $configuration, array $remoteData): void {
		$remoteVersion = $this->remoteVersions->versionOf(document: $remoteData);
		if ($remoteVersion !== null) {
			$configuration->setLocalVersion((string)$remoteVersion);
		}
	}//end storeRemoteVersion()

	/**
	 * The part of a remote document a selection names: all of it for an empty selection.
	 *
	 * @param array $remoteData The remote document.
	 * @param array $selection  The selection; empty = all.
	 *
	 * @return array|null The document to import, or null when the selection names nothing in it.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportSelection is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function selectedPart(array $remoteData, array $selection): ?array {
		if (ImportSelection::isEmpty(selection: $selection) === true) {
			return $remoteData;
		}

		$data = ImportSelection::filter(document: $remoteData, selection: $selection);
		if (ImportSelection::hasContent(filtered: $data) === false) {
			return null;
		}

		return $data;
	}//end selectedPart()

	/**
	 * Track what an import returned on the configuration, save it, and log the import.
	 *
	 * @param Configuration $configuration The configuration.
	 * @param array         $result        The import results.
	 * @param bool          $whole         Whether the whole document was imported.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function record(Configuration $configuration, array $result, bool $whole): void {
		$this->trackImported(configuration: $configuration, result: $result);
		$this->logImported(configuration: $configuration, context: (['whole' => $whole] + $this->importCounts(result: $result)));
	}//end record()

	/**
	 * Track every register, schema and object an import returned on the configuration, and save it.
	 *
	 * @param Configuration $configuration The configuration.
	 * @param array         $result        The import results.
	 *
	 * @return void
	 */
	private function trackImported(Configuration $configuration, array $result): void {
		$configuration->setRegisters($this->mergeIds(existing: $configuration->getRegisters(), entities: $result['registers'] ?? []));
		$configuration->setSchemas($this->mergeIds(existing: $configuration->getSchemas(), entities: $result['schemas'] ?? []));
		$configuration->setObjects($this->mergeIds(existing: $configuration->getObjects(), entities: $result['objects'] ?? []));
		$this->configurationMapper->update($configuration);
	}//end trackImported()

	/**
	 * Log that a configuration was imported.
	 *
	 * @param Configuration        $configuration The configuration.
	 * @param array<string, mixed> $context       What was imported: `whole` and the counts per kind.
	 *
	 * @return void
	 */
	private function logImported(Configuration $configuration, array $context): void {
		$this->logger->info(
			message: '[ConfigurationService] Imported configuration ' . $configuration->getId(),
			context: (['file' => __FILE__, 'line' => __LINE__] + $context)
		);
	}//end logImported()

	/**
	 * How many registers, schemas and objects an import returned.
	 *
	 * @param array $result The import results.
	 *
	 * @return array{registers: int, schemas: int, objects: int} The counts.
	 */
	private function importCounts(array $result): array {
		return [
			'registers' => count($result['registers'] ?? []),
			'schemas' => count($result['schemas'] ?? []),
			'objects' => count($result['objects'] ?? []),
		];
	}//end importCounts()

	/**
	 * Add the ids of imported entities to a tracked id list, without duplicates.
	 *
	 * @param array|null $existing Ids already tracked.
	 * @param array $entities Entities the import returned.
	 *
	 * @return array<int, int>
	 */
	private function mergeIds(array|null $existing, array $entities): array {
		$ids = array_values($existing ?? []);
		foreach ($entities as $entity) {
			if (($entity instanceof Entity) === false) {
				continue;
			}

			$id = $entity->getId();
			if ($id !== null && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end mergeIds()
}//end class
