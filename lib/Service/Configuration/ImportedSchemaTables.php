<?php

/**
 * ImportedSchemaTables: reconciles the magic table of every imported schema.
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * Creates or syncs the magic table of each imported schema in every register
 * that lists it.
 *
 * `ensureTableForRegisterSchema()` creates the table when absent and, when it
 * already exists, syncs missing or retyped columns. A schema may belong to
 * several registers, each with its own physical table, so every owning
 * register is reconciled. Failures are logged and never thrown: a table that
 * cannot be reconciled must not lose the rest of an otherwise successful import.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportedSchemaTables {

	/**
	 * Finds the registers that list a schema.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Creates or syncs a schema's table in a register.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $magicMapper;

	/**
	 * Constructor.
	 *
	 * @param array{registers: RegisterMapperInterface, tables: MagicMapperInterface} $mappers The register mapper, which finds the
	 *                                                                                         registers that list a schema, and the
	 *                                                                                         magic mapper, which creates or syncs a
	 *                                                                                         schema's table in a register.
	 * @param LoggerInterface                                                         $logger  Records the tables that could not be reconciled.
	 */
	public function __construct(array $mappers, private readonly LoggerInterface $logger) {
		$this->registerMapper = $mappers['registers'];
		$this->magicMapper    = $mappers['tables'];
	}//end __construct()

	/**
	 * Reconcile the magic table of every persisted schema among the imported entries.
	 *
	 * @param array $schemas The imported entries; those that are not a schema with an id are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function reconcile(array $schemas): void {
		foreach (self::persistedSchemas(schemas: $schemas) as $schema) {
			$this->reconcileOwnedBy(schema: $schema);
		}
	}//end reconcile()

	/**
	 * The entries of an import result that are schemas with an id.
	 *
	 * @param array $schemas The imported entries.
	 *
	 * @return Schema[] The persisted schemas, in order.
	 */
	private static function persistedSchemas(array $schemas): array {
		$persisted = [];
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema && $schema->getId() !== null) {
				$persisted[] = $schema;
			}
		}

		return $persisted;
	}//end persistedSchemas()

	/**
	 * Reconcile the magic table of a schema in every register that owns it.
	 *
	 * @param Schema $schema The imported schema.
	 *
	 * @return void
	 */
	private function reconcileOwnedBy(Schema $schema): void {
		$registerIds = $this->registerIdsOwning(schemaId: (int)$schema->getId());
		if ($registerIds === null) {
			return;
		}

		foreach ($registerIds as $registerId) {
			$this->reconcileIn(schema: $schema, registerId: $registerId);
		}
	}//end reconcileOwnedBy()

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
				context: ['schema_id' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end registerIdsOwning()

	/**
	 * Create or sync a schema's magic table in one register (RBAC and multitenancy bypassed);
	 * a failure is logged, never thrown.
	 *
	 * @param Schema $schema     The imported schema.
	 * @param mixed  $registerId The owning register's id.
	 *
	 * @return void
	 */
	private function reconcileIn(Schema $schema, mixed $registerId): void {
		try {
			$this->ensureIn(schema: $schema, registerId: $registerId);
		} catch (\Exception $e) {
			$this->warn(
				message: '[ImportHandler] Failed to reconcile magic table for imported schema',
				context: [
					'schema_id' => (int)$schema->getId(),
					'schema_slug' => $schema->getSlug(),
					'register_id' => $registerId,
					'error' => $e->getMessage(),
				]
			);
		}
	}//end reconcileIn()

	/**
	 * Create or sync a schema's magic table in one register, found with RBAC and multitenancy bypassed.
	 *
	 * @param Schema $schema     The imported schema.
	 * @param mixed  $registerId The owning register's id.
	 *
	 * @return void
	 */
	private function ensureIn(Schema $schema, mixed $registerId): void {
		$register = $this->registerMapper->find(id: (int)$registerId, _rbac: false, _multitenancy: false);
		$this->magicMapper->ensureTableForRegisterSchema(register: $register, schema: $schema);
	}//end ensureIn()

	/**
	 * Log a table that could not be reconciled, naming this file first as the earlier warnings did.
	 *
	 * @param string               $message The warning.
	 * @param array<string, mixed> $context The schema, the register when there is one, and the error.
	 *
	 * @return void
	 */
	private function warn(string $message, array $context): void {
		$this->logger->warning(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end warn()
}//end class
