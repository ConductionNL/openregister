<?php

/**
 * Creates the flow-run table.
 *
 * A run has to outlive the request that started it, or a Wait step, a
 * sub-flow, run history, retry, and executing a flow off the triggering
 * request are all impossible. This is the table that makes those possible.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `openregister_flow_runs`.
 */
class Version1Date20260724120000 extends SimpleMigrationStep {
	/**
	 * The openregister_flow_runs table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/flow-runs-table.json';

	/**
	 * Create the flow-run table.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_flow_runs') === true) {
			$output->info(message: 'openregister_flow_runs already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_flow_runs');

		$output->info(message: 'Created openregister_flow_runs table');

		return $schema;
	}//end changeSchema()
}//end class
