<?php

/**
 * Configuration bundles — the one table a binding needs.
 *
 * A bundle binds one configuration to many subjects. Its VALUES need no table:
 * `openregister_config_values` already carries the bundle layer, so a bundle's
 * permissions, notification rules and lifecycle settings are rows at
 * `layer = 'bundle'` keyed by the bundle name. What was missing is the binding
 * itself, which is this table.
 *
 * The unique index is on the subject, not on the pair. A subject follows at
 * most one bundle, because the explainer's chain has one bundle slot between
 * register and subject and a second bundle would need a precedence rule nobody
 * has written.
 *
 * Idempotent: the table is created only when absent.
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
 * Create the configuration binding table.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
class Version1Date20261112000000 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/config-bindings-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_config_bindings') === true) {
			return $schema;
		}

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_config_bindings');
		$output->info('Created openregister_config_bindings table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
