<?php

/**
 * Persistence of schemas the standards import creates or merges
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaInterface;
use Psr\Log\LoggerInterface;

/**
 * Persists imported schemas, links them to a register and applies confirmed source merges.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class SchemaImportPersister {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface    $schemaMapper     Schema persistence.
	 * @param RegisterMapperInterface  $registerMapper   Register lookup/association.
	 * @param ?SchemaVersioningService $schemaVersioning Classifies, versions and logs a merged definition change (#4102).
	 * @param LoggerInterface          $logger           Logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly ?SchemaVersioningService $schemaVersioning,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Persist a freshly-imported schema.
	 *
	 * @param ImportedSchemaInterface $imported The mapped schema.
	 *
	 * @return Schema The persisted schema entity.
	 */
	public function persistNew(ImportedSchemaInterface $imported): Schema {
		// Use the canonical creation path so the schema gets its uuid, slug,
		// version, facet configuration and delta extraction. Hand-rolling
		// hydrate()+insert() bypasses cleanObject() and inserts a NULL uuid,
		// which the NOT NULL constraint on oc_openregister_schemas rejects.
		return $this->schemaMapper->createFromArray($imported->toSchemaArray());
	}//end persistNew()

	/**
	 * Apply a confirmed merge to an imported schema and persist it.
	 *
	 * The caller confirmed each conflict, but the merge still changes the
	 * definition, so it is classified, versioned and recorded as every
	 * definition update is (#4102). Classified before the properties move.
	 *
	 * @param Schema $schema The schema.
	 * @param array<string, mixed> $diff The merge result.
	 *
	 * @return Schema The updated schema entity.
	 */
	public function applyMerge(Schema $schema, array $diff): Schema {
		$changeSet = $this->classifyMerge(schema: $schema, merged: $diff['merged']);

		$schema->setProperties($diff['merged']);
		$schema->setConfiguration($this->refreshedConfiguration(configuration: ($schema->getConfiguration() ?? []), diff: $diff));

		$schema = $this->schemaMapper->update($schema);
		if ($changeSet !== null) {
			$this->recordMerge(schema: $schema, changeSet: $changeSet);
		}

		return $schema;
	}//end applyMerge()

	/**
	 * Associate a newly-imported schema with a target register (best-effort).
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId The schema id.
	 *
	 * @return void
	 */
	public function associateWithRegister(int $registerId, int $schemaId): void {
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
	 * @param int $schemaId The schema id.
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

	/**
	 * Record a persisted source merge in the schema changelog.
	 *
	 * @param Schema $schema The persisted schema.
	 * @param SchemaChangeSet $changeSet The classified change set.
	 *
	 * @return void
	 */
	private function recordMerge(Schema $schema, SchemaChangeSet $changeSet): void {
		$this->schemaVersioning?->recordChange(
			schemaId: (int)$schema->getId(),
			record: new SchemaChangeRecord(changeSet: $changeSet, acknowledged: false, version: $schema->getVersion(), origin: 'source merge')
		);
	}//end recordMerge()

	/**
	 * Classify the merged definition and bump the schema's version when it changes anything.
	 *
	 * @param Schema $schema The schema, still holding its current definition.
	 * @param array<string, mixed> $merged The merged properties.
	 *
	 * @return SchemaChangeSet|null The change set, or null without versioning.
	 */
	private function classifyMerge(Schema $schema, array $merged): ?SchemaChangeSet {
		$changeSet = $this->schemaVersioning?->classify(
			existing: $schema,
			incoming: new IncomingDefinition(definition: ['properties' => $merged, 'required' => ($schema->getRequired())])
		);
		if ($changeSet !== null && $changeSet->hasChanges() === true) {
			$schema->setVersion($this->schemaVersioning->nextVersion(existing: $schema, changeSet: $changeSet));
		}

		return $changeSet;
	}//end classifyMerge()

	/**
	 * Refresh the import baseline + jsonld block from the new source.
	 *
	 * So the next update-from-source diffs against what was actually applied.
	 *
	 * @param array<string, mixed> $configuration The schema's configuration.
	 * @param array<string, mixed> $diff The merge result.
	 *
	 * @return array<string, mixed> The refreshed configuration.
	 */
	private function refreshedConfiguration(array $configuration, array $diff): array {
		$incomingSource = $this->arrayAt(diff: $diff, key: 'incomingSource');
		if ($incomingSource !== null) {
			$incomingSource['baseline'] = $diff['merged'];
			$configuration['importSource'] = $incomingSource;
		}

		$jsonld = $this->arrayAt(diff: $diff, key: 'jsonld');
		if ($jsonld !== null && $jsonld !== []) {
			$configuration['jsonld'] = $jsonld;
		}

		return $configuration;
	}//end refreshedConfiguration()

	/**
	 * An array entry of the merge result, or null when it is absent or not an array.
	 *
	 * @param array<string, mixed> $diff The merge result.
	 * @param string $key The entry.
	 *
	 * @return array<string, mixed>|null The entry, or null.
	 */
	private function arrayAt(array $diff, string $key): ?array {
		if (isset($diff[$key]) === true && is_array($diff[$key]) === true) {
			return $diff[$key];
		}

		return null;
	}//end arrayAt()
}//end class
