<?php

/**
 * The log lines of the seed data import.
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
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Psr\Log\LoggerInterface;

/**
 * Writes what the seed data import does to the log: its start and summary, the
 * register it targets, a schema it cannot resolve, and the magic table it
 * pre-creates.
 *
 * Moved out of ImportHandler unchanged, messages and context keys included.
 * logSeedTargetRegister() also sets the seed's target register id, as before.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class SeedImportLog
{

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Log, at debug level, the start of a seed data import.
	 *
	 * @param SeedImport $seed     The seed import, with its target register resolved.
	 * @param array      $seedData The `seedData` section of the configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedDataImportStart(SeedImport $seed, array $seedData): void {
		$this->logger->debug(
			message: '[ImportHandler] Importing seed data objects',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'config_title' => $seed->configData['info']['title'] ?? 'unknown',
				'description' => $seedData['description'] ?? 'no description',
				'object_types' => array_keys($seedData['objects']),
				'target_register' => $seed->targetRegisterId,
			]
		);
	}//end logSeedDataImportStart()

	/**
	 * Log the summary line of a seed import, carrying its counts.
	 *
	 * @param SeedImport $seed The finished seed import.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedImportComplete(SeedImport $seed): void {
		// Info: the summary line, carrying counts. One per import, and the
		// thing you actually want when asking what an import did.
		$this->logger->info(
			message: '[ImportHandler] Seed data import complete',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'config_title' => $seed->configData['info']['title'] ?? 'unknown',
				'imported' => count($seed->result['objects']),
				'related_files' => $seed->result['relatedFiles'] ?? 0,
				'related_notes' => $seed->result['relatedNotes'] ?? 0,
				'related_tasks' => $seed->result['relatedTasks'] ?? 0,
			]
		);
	}//end logSeedImportComplete()

	/**
	 * Record the target register's id and log which register seed objects go to.
	 *
	 * @param SeedImport $seed The seed pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedTargetRegister(SeedImport $seed): void {
		$seed->targetRegisterId = 0;
		if ($seed->targetRegister === null) {
			$this->logger->warning(
				message: '[ImportHandler] No register found for seedData - using register 0',
				context: ['file' => __FILE__, 'line' => __LINE__, 'appId' => $seed->appId, 'config_title' => $seed->configData['info']['title'] ?? 'unknown']
			);
			return;
		}

		$seed->targetRegisterId = $seed->targetRegister->getId();
		$this->logSeedTarget(seed: $seed);
	}//end logSeedTargetRegister()

	/**
	 * Log, at debug level, the register seed data will be imported into.
	 *
	 * @param SeedImport $seed The seed import, with its target register set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedTarget(SeedImport $seed): void {
		$this->logger->debug(
			message: '[ImportHandler] SeedData will be imported into register',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'register_id' => $seed->targetRegisterId,
				'register_slug' => $seed->targetRegister->getSlug(),
				'register_title' => $seed->targetRegister->getTitle(),
			]
		);
	}//end logSeedTarget()

	/**
	 * Log that the magic mapper table of a seed's schema is pre-created
	 * before its objects are imported.
	 *
	 * @param SeedImport $seed The seed import.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedTablePrecreate(SeedImport $seed): void {
		$this->logger->debug(
			message: '[ImportHandler] Pre-creating magic mapper table for schema before importing seed objects',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schema_id' => $seed->schema->getId(),
				'schema_slug' => $seed->schemaSlug,
				'register_id' => $seed->targetRegisterId,
			]
		);
	}//end logSeedTablePrecreate()

	/**
	 * Log that the magic mapper table of a seed's schema could not be
	 * pre-created; the import goes on without it.
	 *
	 * @param SeedImport $seed  The seed import.
	 * @param \Exception $error What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function logSeedTableFailure(SeedImport $seed, \Exception $error): void {
		$this->logger->warning(
			message: '[ImportHandler] Failed to pre-create magic mapper table',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schema_slug' => $seed->schemaSlug,
				'register_id' => $seed->targetRegisterId,
				'error' => $error->getMessage(),
			]
		);
	}//end logSeedTableFailure()

	/**
	 * Warn that a seed schema cannot be resolved, so its seed objects are skipped.
	 *
	 * @param SeedImport $seed  The seed pass, positioned on the schema.
	 * @param \Throwable $error Why the stored lookup failed.
	 * @param array      $availableSchemas The schema slugs this import has resolved so far.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function warnUnresolvableSeedSchema(SeedImport $seed, \Throwable $error, array $availableSchemas): void {
		$this->logger->warning(
			message: "[ImportHandler] Skipping seed data for schema '{$seed->schemaSlug}' - schema not resolvable: " . $error->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'appId' => $seed->appId,
				'error' => $error->getMessage(),
				'availableSchemasInMap' => $availableSchemas,
			]
		);
	}//end warnUnresolvableSeedSchema()
}//end class
