<?php

/**
 * The magic tables of the schemas an `application` configuration import puts in its register.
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

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableLifecycleInterface;
use Psr\Log\LoggerInterface;

/**
 * Provisions the magic table of each schema in an application register; a failure is logged, not thrown.
 *
 * Moved out of ApplicationRegisterImport unchanged.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ApplicationMagicTables {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Where a failed table is reported.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Provision the magic table of every imported schema in an application register.
	 *
	 * EAGER MAGIC-TABLE CREATION (fixes #1615): every imported schema, not
	 * just those that ship seed data. Without this, log-style schemas
	 * (call_log, job_log, synchronization_log, …), which typically have no
	 * seed data, never get their `oc_openregister_table_{registerId}_{schemaId}`
	 * table on `occ app:enable`, and the first runtime write from a service
	 * like CallService throws "relation does not exist". Idempotent on
	 * re-import: ensureTableForRegisterSchema short-circuits when the table
	 * already exists. A failure is logged so the rest of the import completes.
	 *
	 * @param Register                      $register    The application register.
	 * @param array                         $schemas     The imported schemas; entries that are no Schema are skipped.
	 * @param ObjectTableLifecycleInterface $magicMapper The magic mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function ensure(Register $register, array $schemas, ObjectTableLifecycleInterface $magicMapper): void {
		foreach (self::registerSchemas(register: $register, schemas: $schemas) as $pair) {
			$this->ensureApplicationMagicTable(pair: $pair, magicMapper: $magicMapper);
		}
	}//end ensure()

	/**
	 * The application register paired with each imported schema; entries that are no Schema are left out.
	 *
	 * @param Register $register The application register.
	 * @param array    $schemas  The imported schemas.
	 *
	 * @return list<RegisterSchema> One pair per Schema, in order.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function registerSchemas(Register $register, array $schemas): array {
		$pairs = [];
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema === true) {
				$pairs[] = new RegisterSchema(register: $register, schema: $schema);
			}
		}

		return $pairs;
	}//end registerSchemas()

	/**
	 * Pre-create the magic mapper table of one schema of an auto-created register; a failure is logged, not thrown.
	 *
	 * @param RegisterSchema                $pair        The auto-created register and the schema.
	 * @param ObjectTableLifecycleInterface $magicMapper The magic mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function ensureApplicationMagicTable(RegisterSchema $pair, ObjectTableLifecycleInterface $magicMapper): void {
		try {
			$magicMapper->ensureTableForRegisterSchema(register: $pair->register, schema: $pair->schema);
		} catch (\Exception $e) {
			$this->logMagicTableFailure(pair: $pair, error: $e);
		}
	}//end ensureApplicationMagicTable()

	/**
	 * Log that the magic table of an auto-created register's schema could not be pre-created.
	 *
	 * @param RegisterSchema $pair  The auto-created register and the schema.
	 * @param \Exception     $error Why it failed.
	 *
	 * @return void
	 */
	private function logMagicTableFailure(RegisterSchema $pair, \Exception $error): void {
		$this->logger->warning(
			message: '[ImportHandler] Failed to pre-create magic mapper table for schema during register auto-create',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schema_id' => (int)$pair->schema->getId(),
				'schema_slug' => $pair->schema->getSlug(),
				'register_id' => $pair->register->getId(),
			] + ['error' => $error->getMessage()]
		);
	}//end logMagicTableFailure()
}//end class
