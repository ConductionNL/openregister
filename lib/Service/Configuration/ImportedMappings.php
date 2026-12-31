<?php

/**
 * ImportedMappings: imports the mappings a configuration ships.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingImportStoreInterface;
use OCP\AppFramework\Db\Entity;
use Psr\Log\LoggerInterface;

/**
 * Writes each entry of `components.mappings` with the same find-or-create
 * rule as schemas and registers: matched on its slug (else its name) among the
 * mappings this configuration imported before, created when there is none,
 * and updated only when the import is forced or brings a newer version.
 * A mapping that fails is logged and skipped; it never stops the others.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportedMappings {

	/**
	 * Constructor.
	 *
	 * @param MappingImportStoreInterface $mappings Finds, creates and updates the stored mappings.
	 * @param LoggerInterface             $logger   Records progress, skipped and failed mappings.
	 */
	public function __construct(
		private readonly MappingImportStoreInterface $mappings,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Import every listed mapping, named after its key when it has no name, adding each to `result.mappings`.
	 *
	 * @param ImportRun $run      The import; its slug-to-ID map is filled from the store first.
	 * @param array     $mappings The `components.mappings` map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function importAll(ImportRun $run, array $mappings): void {
		$run->slugsAndIdsMap = $this->mappings->getSlugToIdMap();
		$started = ['totalMappings' => count($mappings), 'mappingKeys' => array_keys($mappings)];
		$this->debug(message: '[ImportHandler] Starting mapping import', context: $started);

		foreach ($mappings as $key => $mappingData) {
			if (isset($mappingData['name']) === false && is_string($key) === true) {
				$mappingData['name'] = $key;
			}

			$this->importComponent(run: $run, component: new ImportComponent(key: $key, data: $mappingData));
		}

		$this->debug(message: '[ImportHandler] Mapping import completed', context: ['importedCount' => count($run->result['mappings'])]);
	}//end importAll()

	/**
	 * Import a single mapping: create it, or update the one this configuration imported before.
	 *
	 * @param ImportRun $run  The import: its slug-to-ID map, configuration, version and force flag.
	 * @param array     $data The mapping data from the JSON config.
	 *
	 * @return (Entity&JsonSerializable)|null The imported mapping, or null when it has no slug or name.
	 *
	 * @throws Exception If the store refuses the write.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function importOne(ImportRun $run, array $data): (Entity&JsonSerializable)|null {
		$slug = $this->slugOf(data: $data);
		if ($slug === null) {
			return null;
		}

		$data = self::withRunDefaults(run: $run, data: $data);

		$existing = $this->existingFor(run: $run, slug: $slug);
		if ($existing === null) {
			return $this->mappings->createFromArray(data: $data);
		}

		// Version check: only update if imported version is higher.
		if ($run->force === false && $this->isCurrent(existing: $existing, data: $data) === true) {
			return $existing;
		}

		return $this->mappings->updateFromArray(id: $existing->getId(), data: $data);
	}//end importOne()

	/**
	 * Import one mapping component, logging and skipping it when it fails.
	 *
	 * @param ImportRun       $run       The import.
	 * @param ImportComponent $component The mapping component.
	 *
	 * @return void
	 */
	private function importComponent(ImportRun $run, ImportComponent $component): void {
		try {
			$mapping = $this->importOne(run: $run, data: $component->data);
			if ($mapping !== null) {
				$run->result['mappings'][] = $mapping;
			}

			$imported = ['mappingSlug' => ($component->data['slug'] ?? $component->key), 'mappingId' => $mapping?->getId()];
			$this->debug(message: '[ImportHandler] Mapping imported successfully', context: $imported);
		} catch (Exception $e) {
			$this->error(message: '[ImportHandler] Failed to import mapping', context: ['mappingKey' => $component->key, 'error' => $e->getMessage()]);
		}
	}//end importComponent()

	/**
	 * The slug an imported mapping is matched on: its slug, else its name. Logs a warning when it has neither.
	 *
	 * @param array<string, mixed> $data The mapping data.
	 *
	 * @return mixed The slug, or null when the mapping is skipped.
	 */
	private function slugOf(array $data): mixed {
		$slug = $data['slug'] ?? $data['name'] ?? null;
		if ($slug === null) {
			$this->logger->warning(
				message: '[ImportHandler] Mapping has no slug or name — skipping',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $slug;
	}//end slugOf()

	/**
	 * A mapping's data associated with the run's configuration, and with the version it is written
	 * with: its own, else the configuration's, else 0.0.1.
	 *
	 * @param ImportRun            $run  The import.
	 * @param array<string, mixed> $data The mapping data.
	 *
	 * @return array<string, mixed> The data to write.
	 */
	private static function withRunDefaults(ImportRun $run, array $data): array {
		$data['configurations'] = [$run->configuration->getUuid()];
		$data['version'] = $data['version'] ?? $run->version ?? '0.0.1';

		return $data;
	}//end withRunDefaults()

	/**
	 * The mapping this configuration imported before under the slug, null when there is none.
	 *
	 * @param ImportRun $run  The import: its slug-to-ID map.
	 * @param string    $slug The mapping's slug (or name).
	 *
	 * @return (Entity&JsonSerializable)|null
	 */
	private function existingFor(ImportRun $run, string $slug): (Entity&JsonSerializable)|null {
		if (isset($run->slugsAndIdsMap[$slug]) === false) {
			return null;
		}

		try {
			return $this->mappings->find(id: $run->slugsAndIdsMap[$slug]);
		} catch (Exception $e) {
			$this->debug(
				message: '[ImportHandler] Existing mapping lookup failed, will create new',
				context: ['slug' => $slug, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end existingFor()

	/**
	 * Whether the stored mapping is at least as new as the imported one (then the import skips it).
	 *
	 * @param Entity&JsonSerializable $existing The stored mapping.
	 * @param array                   $data     The imported mapping data, its version settled.
	 *
	 * @return bool
	 */
	private function isCurrent(Entity&JsonSerializable $existing, array $data): bool {
		$slug            = $data['slug'] ?? $data['name'];
		$importedVersion = $data['version'];
		$existingVersion = ($existing->jsonSerialize()['version'] ?? null) ?? '0.0.0';

		if (version_compare($importedVersion, $existingVersion, '<=') === false) {
			return false;
		}

		$this->logger->debug(
			message: "[ImportHandler] Skipping mapping '{$slug}': v{$importedVersion} <= v{$existingVersion}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return true;
	}//end isCurrent()

	/**
	 * Log at debug level, with this file and line first in the context, as the mapping import always did.
	 *
	 * @param string               $message The message.
	 * @param array<string, mixed> $context The rest of the context.
	 *
	 * @return void
	 */
	private function debug(string $message, array $context): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end debug()

	/**
	 * Log at error level, with this file and line first in the context, as the mapping import always did.
	 *
	 * @param string               $message The message.
	 * @param array<string, mixed> $context The rest of the context.
	 *
	 * @return void
	 */
	private function error(string $message, array $context): void {
		$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end error()
}//end class
