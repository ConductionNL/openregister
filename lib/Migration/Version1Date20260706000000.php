<?php

/**
 * Database migration creating the handoff queue table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * `oc_openregister_handoff_queue` backs `whenUnavailable: queue` handoffs
 * (ADR-051 semantic-object-handoff): a handoff triggered while no installed
 * schema implements the target kind is parked here and drained when a
 * provider appears (schema-save / app-enable listeners + a fallback
 * TimedJob). Mirrors the WebhookLog durable pattern.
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
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the `openregister_handoff_queue` table (idempotent).
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260706000000 extends SimpleMigrationStep {
	/**
	 * The openregister_handoff_queue table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/handoff-queue-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null if no changes.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_handoff_queue') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_handoff_queue');

		$output->info('   ✓ Created openregister_handoff_queue table');

		return $schema;
	}//end changeSchema()
}//end class
