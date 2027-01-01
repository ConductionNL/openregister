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
 * The columns, in flow-steps-table.json, and why they are shaped as they are:
 * - `run_uuid` names the run by uuid rather than row id, because a run is
 *   addressed by uuid everywhere else (API, sub-flow parent pointer), so the
 *   join key is the one callers already hold.
 * - `node_type` is the catalogue id exactly as the node registry publishes it
 *   (`{app}.{node}`), which makes "which node type fails" answerable across
 *   apps and turns a bare id into a detectable defect rather than a silent skip.
 * - `sequence` is the position in the walk, appended across a resume and never
 *   renumbered, so a suspended-then-resumed run reads as one ordered history.
 * - `output` is JSON rather than TEXT: a step output is structured and is read
 *   back into the builder's per-node trace badge.
 * - `error` is TEXT rather than STRING: a thrown message exceeds any length we
 *   pick, and a truncated error is worse than a long one.
 * The indexes serve, in order: every step of one run in walk order
 * (`or_flowstep_run_idx`), failures by node type (`or_flowstep_type_idx`),
 * per-flow history newest first (`or_flowstep_flow_idx`), and retention
 * pruning by age (`or_flowstep_created_idx`).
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
