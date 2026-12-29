<?php

/**
 * Creates the flow-definition table.
 *
 * Runs, links and state were already native tables; only the definition was an
 * OpenRegister object. That asymmetry is what forced the `IFlowResolver`
 * indirection — its whole purpose was to paper over "flows live in a different
 * register per app". One native store removes both the indirection and the
 * per-app duplication (hermiq's `agentflow` register, its own resolver, its own
 * executor).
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `openregister_flows`.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class Version1Date20260803000000 extends SimpleMigrationStep {
	/**
	 * The openregister_flows table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/flows-table.json';

	/**
	 * Create the flow-definition table.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_flows') === true) {
			$output->info(message: 'openregister_flows already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_flows');

		$output->info(message: 'Created openregister_flows table');

		return $schema;
	}//end changeSchema()
}//end class
