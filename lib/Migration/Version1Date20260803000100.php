<?php

/**
 * Creates the flow-run step table.
 *
 * A run already carried its per-node history, but as a `log` JSON blob on the
 * run row. That answers "what happened in this run" and nothing else: "which
 * node type fails most", "show me every failed step for this flow" or "what did
 * node X output last Tuesday" all require loading and walking every blob. One
 * row per node execution makes that history queryable, and gives retention
 * something it can prune per flow.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `openregister_flow_steps`.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
 */
class Version1Date20260803000100 extends SimpleMigrationStep {
	/**
	 * The openregister_flow_steps table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/flow-steps-table.json';

	/**
	 * Create the flow-run step table.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_flow_steps') === true) {
			$output->info(message: 'openregister_flow_steps already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_flow_steps');

		$output->info(message: 'Created openregister_flow_steps table');

		return $schema;
	}//end changeSchema()
}//end class
