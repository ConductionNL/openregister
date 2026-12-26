<?php

/**
 * OpenRegister SharedSchemaSplitWriter
 *
 * Splits one register off a shared schema: a replacement schema, the relinked register and the moved rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SharedSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SharedSchema;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup;
use OCA\OpenRegister\Service\Configuration\SchemaImportOptions;
use OCA\OpenRegister\Service\SchemaSplitRun;

/**
 * Carries out one planned split, inside the caller's transaction.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
final class SharedSchemaSplitWriter {

	/**
	 * Constructor.
	 *
	 * @param SharedSchemaStore     $store     The database connection, the register and schema mappers and the table migrator
	 * @param SharedSchemaOwnership $ownership The import handler, the configuration locator and the attribution rules
	 */
	public function __construct(
		private readonly SharedSchemaStore $store,
		private readonly SharedSchemaOwnership $ownership,
	) {
	}//end __construct()

	/**
	 * Create the replacement schema, relink the register and move its rows.
	 *
	 * @param SchemaSplitRun       $run   The plan entry and the register to split off.
	 * @param array<string, mixed> $split The planned split for that register.
	 *
	 * @return array{newSchemaId: int, rows: int, unmapped: string[], backup: string|null} The outcome.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	public function split(SchemaSplitRun $run, array $split): array {
		$run->register = $this->store->registerMapper->find(id: $run->target, _rbac: false, _multitenancy: false);

		$schema     = $this->createReplacementSchema(run: $run, definition: ($split['definition'] ?? null));
		$run->newId = (int)$schema->getId();
		$this->relink(run: $run);

		$moved = $this->store->migrator->migrate(table: new RegisterSchema(register: $run->register, schema: $schema), oldId: $run->oldId());

		return [
			'newSchemaId' => $run->newId,
			'rows'        => $moved['rows'],
			'unmapped'    => $moved['unmapped'],
			'backup'      => $moved['backup'],
		];
	}//end split()

	/**
	 * Point the register at the replacement schema instead of the shared one.
	 *
	 * @param SchemaSplitRun $run The split run, with its register and new schema id set.
	 *
	 * @return void
	 */
	private function relink(SchemaSplitRun $run): void {
		$run->register->setSchemas(
			schemas: $this->ownership->attribution->replaceSchemaId(
				schemas: $run->register->getSchemas(),
				swap: new SchemaIdSwap(oldId: $run->oldId(), newId: $run->newId)
			)
		);
		$this->store->registerMapper->update($run->register);
	}//end relink()

	/**
	 * The register's own schema entity: imported from its configuration, or cloned from the shared one.
	 *
	 * @param SchemaSplitRun            $run        The split run, with its register set.
	 * @param array<string, mixed>|null $definition The register's configured definition, if any.
	 *
	 * @return Schema The persisted replacement schema.
	 */
	private function createReplacementSchema(SchemaSplitRun $run, ?array $definition): Schema {
		if ($definition !== null) {
			$schema = $this->importConfigured(register: $run->register, definition: $definition);
			if ($schema->getId() !== null) {
				return $schema;
			}
		}

		return $this->cloneShared(register: $run->register, oldId: $run->oldId());
	}//end createReplacementSchema()

	/**
	 * Path A: create the schema from the register's configured definition.
	 *
	 * @param Register             $register   The register being split off.
	 * @param array<string, mixed> $definition Its configured definition.
	 *
	 * @return Schema The imported schema (unsaved when it has no id).
	 */
	private function importConfigured(Register $register, array $definition): Schema {
		return $this->ownership->importHandler->importSchema(
			definition: new ImportedSchemaLookup(
				data: $definition,
				registerSchemaIds: [],
				options: new SchemaImportOptions(
					owner: $register->getOwner(),
					appId: $register->getApplication(),
					version: (string)($definition['version'] ?? '0.0.1'),
					force: true
				)
			),
			slugsAndIdsMap: $this->store->schemaMapper->getSlugToIdMap()
		);
	}//end importConfigured()

	/**
	 * Path B: clone the shared entity's content into a new schema for the register's application.
	 *
	 * @param Register $register The register being split off.
	 * @param int      $oldId    The shared schema id being left behind.
	 *
	 * @return Schema The newly created schema.
	 */
	private function cloneShared(Register $register, int $oldId): Schema {
		$source = $this->store->schemaMapper->find(id: $oldId, _rbac: false, _multitenancy: false);
		$clone  = $source->jsonSerialize();
		unset($clone['id'], $clone['uuid'], $clone['uri'], $clone['created'], $clone['updated']);
		$clone['application'] = $register->getApplication();

		// No `getId() === null` check: createFromArray() returns a persisted
		// Schema whose id the mapper has already assigned, and it throws rather
		// than handing back an unsaved one.
		return $this->store->schemaMapper->createFromArray(object: $clone);
	}//end cloneShared()
}//end class
