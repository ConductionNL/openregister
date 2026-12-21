<?php

/**
 * ImportedSchemaWriter — stores a schema imported from a standard and reads its import source.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * The storage side of the schema import API: the imported schema, its register, and its recorded source.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class ImportedSchemaWriter {
	/**
	 * Wire the collaborators.
	 *
	 * @param SchemaMapperInterface    $schemaMapper     Schema persistence.
	 * @param RegisterMapperInterface  $registerMapper   Register lookup/association.
	 * @param LoggerInterface          $logger           Logs a register association that failed.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The import options a request's parameters name.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ImportOptions The options.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportOptions is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function optionsFrom(array $params): ImportOptions {
		return ImportOptions::fromArray($params);
	}//end optionsFrom()

	/**
	 * The schema with this id, or null when there is none.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|null The schema, or null.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function find(int $id): ?Schema {
		try {
			return $this->schemaMapper->find($id);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end find()

	/**
	 * The recorded import source of a schema, if any.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return mixed The `importSource` configuration entry, or null.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function importSourceOf(Schema $schema): mixed {
		return (($schema->getConfiguration() ?? [])['importSource'] ?? null);
	}//end importSourceOf()

	/**
	 * The update-from-source request for a schema, with the conflicts its caller confirmed.
	 *
	 * @param Schema $schema   The imported schema.
	 * @param mixed  $resolved The `resolveConflicts` parameter as given.
	 *
	 * @return SourceUpdate The update request.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function sourceUpdateFor(Schema $schema, mixed $resolved): SourceUpdate {
		if (is_array($resolved) === false) {
			$resolved = [];
		}

		return new SourceUpdate(
			importSource: $this->importSourceOf(schema: $schema),
			currentProperties: $schema->getProperties(),
			resolvedConflicts: array_values(array_filter($resolved, 'is_string'))
		);
	}//end sourceUpdateFor()

	/**
	 * Persist a freshly-imported schema and associate it with the target register.
	 *
	 * Uses the canonical creation path so the schema gets its uuid, slug,
	 * version, facet configuration and delta extraction. Hand-rolling
	 * hydrate()+insert() bypasses cleanObject() and inserts a NULL uuid,
	 * which the NOT NULL constraint on oc_openregister_schemas rejects.
	 *
	 * @param ImportedSchemaInterface $imported   The mapped schema.
	 * @param int|null                $registerId The register to associate it with, or null.
	 *
	 * @return Schema The persisted schema entity.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function store(ImportedSchemaInterface $imported, ?int $registerId): Schema {
		$schema = $this->schemaMapper->createFromArray($imported->toSchemaArray());
		if ($registerId !== null) {
			$this->associateWithRegister(registerId: $registerId, schemaId: (int)$schema->getId());
		}

		return $schema;
	}//end store()

	/**
	 * Associate a newly-imported schema with a target register (best-effort).
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return void
	 */
	private function associateWithRegister(int $registerId, int $schemaId): void {
		try {
			$this->addSchemaTo(register: $this->registerMapper->find($registerId), schemaId: $schemaId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SchemaImportController] Could not associate imported schema with register',
				['register' => $registerId, 'schema' => $schemaId, 'error' => $e->getMessage()]
			);
		}

	}//end associateWithRegister()

	/**
	 * Add a schema to a register's schema list, when it is not on it yet.
	 *
	 * @param Register $register The register.
	 * @param int      $schemaId The schema id.
	 *
	 * @return void
	 */
	private function addSchemaTo(Register $register, int $schemaId): void {
		$schemas = $register->getSchemas();
		if (in_array($schemaId, $schemas, false) === false) {
			$schemas[] = $schemaId;
			$register->setSchemas($schemas);
			$this->registerMapper->update($register);
		}
	}//end addSchemaTo()
}//end class
