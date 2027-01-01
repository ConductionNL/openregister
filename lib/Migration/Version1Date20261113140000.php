<?php

/**
 * The text disclosure table and the per-step outcomes of an anonymisation run.
 *
 * `openregister_text_disclosures` holds one row per external call that
 * carried a document's text (service, host, moment, byte count; never the
 * text). `openregister_anonymisation_log.steps` holds, per run, the outcome
 * of every content-altering step as JSON.
 *
 * Idempotent: the table and the column are created only when absent.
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
 * @spec openspec/specs/anonymisation-disclosure/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the text disclosure table and the anonymisation log's steps column.
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md
 */
class Version1Date20261113140000 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/text-disclosures-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$this->createDisclosures(schema: $schema, output: $output);
		$this->addLogSteps(schema: $schema, output: $output);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Create the text disclosures table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output for the migration process.
	 *
	 * @return void
	 */
	private function createDisclosures(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_text_disclosures') === true) {
			return;
		}

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_text_disclosures');
		$output->info('Created openregister_text_disclosures table');
	}//end createDisclosures()

	/**
	 * Add the steps column to the anonymisation log when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output for the migration process.
	 *
	 * @return void
	 */
	private function addLogSteps(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_anonymisation_log') === false) {
			return;
		}

		$log = $schema->getTable('openregister_anonymisation_log');
		if ($log->hasColumn('steps') === false) {
			$log->addColumn('steps', Types::TEXT, ['notnull' => false]);
			$output->info('Added steps to openregister_anonymisation_log');
		}
	}//end addLogSteps()
}//end class
