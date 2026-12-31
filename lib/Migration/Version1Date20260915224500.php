<?php

/**
 * Configuration as a deployment — the four tables the lifecycle needs.
 *
 * `openregister_config_sets` is a set of pending values with its author and
 * its approval. `openregister_config_drafts` holds one pending value per
 * address, beside the live value it was taken against. `openregister_config_
 * deployments` is the append-only history: each row carries, per address, the
 * value that was there before and the value that replaced it, which is what
 * makes a rollback an apply rather than a reconstruction.
 * `openregister_config_values` holds the layered live values below the
 * instance, and at the instance layer it holds the provenance the explainer
 * reads: which deployment last moved the value.
 *
 * Idempotent: each table is created only when absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the configuration deployment tables.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
class Version1Date20260915224500 extends TargetedMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables it creates, in creation order: each with its
	 * columns (name => [type, options]) and its indexes (name => [columns, unique]), and a `comments` map that
	 * explains the columns and indexes whose purpose is not obvious. Every table's primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/config-deployment-tables.json';

	/**
	 * Change the database schema: create each table of TABLES_FILE that is missing.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// The draft set, pending value, deployment history and layered value tables, each only when missing.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$output->info('Created ' . $tableName . ' table');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
