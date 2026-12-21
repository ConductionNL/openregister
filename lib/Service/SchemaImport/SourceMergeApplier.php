<?php

/**
 * SourceMergeApplier — applies a confirmed update-from-source merge to an imported schema.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;

/**
 * Persists a confirmed source merge, versioned and recorded as every definition update is.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class SourceMergeApplier {
	/**
	 * Wire the collaborators.
	 *
	 * @param SchemaMapperInterface    $schemaMapper     Schema persistence.
	 * @param ?SchemaVersioningService $schemaVersioning Classifies, versions and logs a merged definition change (#4102).
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ?SchemaVersioningService $schemaVersioning = null,
	) {
	}//end __construct()

	/**
	 * Apply a confirmed merge to an imported schema and persist it.
	 *
	 * The caller confirmed each conflict, but the merge still changes the
	 * definition, so it is classified, versioned and recorded as every
	 * definition update is (#4102). Classified before the properties move.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $diff   The merge result.
	 *
	 * @return Schema The updated schema entity.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function apply(Schema $schema, array $diff): Schema {
		$changeSet = $this->classifyMerge(schema: $schema, merged: $diff['merged']);

		$schema->setProperties($diff['merged']);
		$schema->setConfiguration($this->refreshedConfiguration(configuration: ($schema->getConfiguration() ?? []), diff: $diff));

		$schema = $this->schemaMapper->update($schema);
		if ($changeSet !== null) {
			$this->recordMerge(schema: $schema, changeSet: $changeSet);
		}

		return $schema;
	}//end apply()

	/**
	 * Record a persisted source merge in the schema changelog.
	 *
	 * @param Schema          $schema    The persisted schema.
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
	 * @param Schema               $schema The schema, still holding its current definition.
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
	 * @param array<string, mixed> $diff          The merge result.
	 *
	 * @return array<string, mixed> The refreshed configuration.
	 */
	private function refreshedConfiguration(array $configuration, array $diff): array {
		$incomingSource = $this->arrayAt(diff: $diff, key: 'incomingSource');
		if ($incomingSource !== null) {
			$incomingSource['baseline']    = $diff['merged'];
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
	 * @param string               $key  The entry.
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
