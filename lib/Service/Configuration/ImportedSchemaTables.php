<?php

/**
 * Reconciles the magic tables of the schemas an import touched.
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
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableLifecycleInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates or syncs the magic table of every imported schema in every register that owns it.
 *
 * `ensureTableForRegisterSchema()` creates the table when absent and, when it
 * already exists, syncs missing or retyped columns. Running it after an import
 * closes the gap where an existing schema in an existing register, with no seed
 * data, never had its physical table reconciled after a property was added
 * (see #2082).
 *
 * Failures are logged and never thrown: a table that cannot be reconciled must
 * not lose the rest of an otherwise successful import.
 *
 * Moved out of ImportHandler unchanged, log messages included; the `file` and
 * `line` of the log context now name this class.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class ImportedSchemaTables
{

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface       $registerMapper Finds the registers that own a schema.
	 * @param ObjectTableLifecycleInterface $magicMapper    Creates or syncs the magic tables.
	 * @param LoggerInterface               $logger         The logger.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly ObjectTableLifecycleInterface $magicMapper,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Reconcile the magic table of every persisted schema among the imported entries.
	 *
	 * @param array $schemas The imported entries; entries that are not schemas with an id are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function reconcile(array $schemas): void {
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema && $schema->getId() !== null) {
				$this->reconcileTablesOf(schema: $schema);
			}
		}
	}//end reconcile()

	/**
	 * Reconcile the magic table of a schema in every register that owns it.
	 *
	 * @param Schema $schema The imported schema.
	 *
	 * @return void
	 */
	private function reconcileTablesOf(Schema $schema): void {
		$registerIds = $this->registerIdsOwning(schemaId: (int)$schema->getId());
		if ($registerIds === null) {
			return;
		}

		foreach ($registerIds as $registerId) {
			$this->reconcileTable(schema: $schema, registerId: $registerId);
		}
	}//end reconcileTablesOf()

	/**
	 * The ids of the registers that list a schema; a failing lookup is logged and gives none.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return array|null The register ids, or null when they cannot be resolved.
	 */
	private function registerIdsOwning(int $schemaId): ?array {
		try {
			return $this->registerMapper->getAllRegisterIdsWithSchema(schemaId: $schemaId);
		} catch (\Exception $e) {
			$this->warn(
				message: '[ImportHandler] Could not resolve registers for imported schema; magic table not reconciled',
				line: __LINE__,
				context: ['schema_id' => $schemaId],
				error: $e
			);
			return null;
		}
	}//end registerIdsOwning()

	/**
	 * Create or sync a schema's magic table in one register; a failure is logged, never thrown.
	 *
	 * The register is read with RBAC and multitenancy bypassed.
	 *
	 * @param Schema $schema     The imported schema.
	 * @param mixed  $registerId The owning register's id.
	 *
	 * @return void
	 */
	private function reconcileTable(Schema $schema, mixed $registerId): void {
		try {
			$register = $this->registerMapper->find(id: (int)$registerId, _rbac: false, _multitenancy: false);
			$this->magicMapper->ensureTableForRegisterSchema(register: $register, schema: $schema);
		} catch (\Exception $e) {
			$this->warn(
				message: '[ImportHandler] Failed to reconcile magic table for imported schema',
				line: __LINE__,
				context: $this->tableContext(schema: $schema, registerId: $registerId),
				error: $e
			);
		}
	}//end reconcileTable()

	/**
	 * The log context naming the schema and register a failed reconcile was for.
	 *
	 * @param Schema $schema     The imported schema.
	 * @param mixed  $registerId The owning register's id.
	 *
	 * @return array{schema_id: int, schema_slug: ?string, register_id: mixed} The context.
	 */
	private function tableContext(Schema $schema, mixed $registerId): array {
		return [
			'schema_id' => (int)$schema->getId(),
			'schema_slug' => $schema->getSlug(),
			'register_id' => $registerId,
		];
	}//end tableContext()

	/**
	 * Log a warning with this file, the calling line and the error's message around the given context.
	 *
	 * @param string     $message The warning.
	 * @param int        $line    The line the warning is raised on.
	 * @param array      $context What the warning is about.
	 * @param \Exception $error   The error that was caught.
	 *
	 * @return void
	 */
	private function warn(string $message, int $line, array $context, \Exception $error): void {
		$this->logger->warning(
			message: $message,
			context: ['file' => __FILE__, 'line' => $line] + $context + ['error' => $error->getMessage()]
		);
	}//end warn()
}//end class
