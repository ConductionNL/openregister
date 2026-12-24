<?php

/**
 * MigrateImportSourceSnapshots: rewrites the provenance of schemas imported from the bundled
 * Schema.org and GGM snapshots into the provider block, so they can be checked against live.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\SnapshotProvenanceMigration;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Repair step: every schema whose importSource has snapshotVersion and no provider gets the
 * provider block. Idempotent: a migrated block has a provider, so a second run writes nothing.
 * Never throws: a schema that cannot be saved is reported and left for the next run.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
 */
class MigrateImportSourceSnapshots implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface       $schemas   The schema mapper.
	 * @param SnapshotProvenanceMigration $migration The block rewrite.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly SnapshotProvenanceMigration $migration,
	) {
	}//end __construct()

	/**
	 * Human-readable step name surfaced in occ and the admin UI.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
	 */
	#[\Override]
	public function getName(): string {
		return 'Move the provenance of schemas imported from bundled snapshots to their schema provider';
	}//end getName()

	/**
	 * Migrate every snapshot-era provenance block.
	 *
	 * @param IOutput $output Migration output handle.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$migrated = 0;
		foreach ($this->schemas->findAllWithConfigurationKey(key: 'importSource', _multitenancy: false) as $schema) {
			$migrated += $this->migrateSchema(schema: $schema, output: $output);
		}

		$output->info(sprintf('%d imported schema(s) now name their schema provider.', $migrated));
	}//end run()

	/**
	 * Migrate one schema's block and save it.
	 *
	 * @param Schema  $schema The schema.
	 * @param IOutput $output Migration output handle.
	 *
	 * @return int 1 when the schema was migrated, else 0.
	 */
	private function migrateSchema(Schema $schema, IOutput $output): int {
		$configuration = ($schema->getConfiguration() ?? []);
		$block         = $this->migration->migrate(importSource: (array) ($configuration['importSource'] ?? []));
		if ($block === null) {
			return 0;
		}

		try {
			$schema->setConfiguration(array_merge($configuration, ['importSource' => $block]));
			$this->schemas->update($schema);
		} catch (Throwable $e) {
			$output->warning(sprintf('Schema %s kept its snapshot provenance: %s', (string) $schema->getSlug(), $e->getMessage()));
			return 0;
		}

		return 1;
	}//end migrateSchema()
}//end class
