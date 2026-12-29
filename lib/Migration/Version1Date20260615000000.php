<?php

/**
 * Integration-leaf foundation tables — public case-token links + page-level
 * analytics series.
 *
 * Creates two additive tables backing the two leaf-foundation surfaces:
 *
 *  - openregister_case_tokens: one row per public "track your case" link.
 *    Binds an opaque token to an object (register / schema / uuid) with a
 *    lifecycle (created / expires / revoked) so the anonymous resolve
 *    endpoint can fail-closed.
 *  - openregister_analytics_series: one row per page-level chart series a
 *    leaf registers (labels + datasets JSON, chart type, visibility scope)
 *    so a dashboard widget can render pre-computed series without a
 *    per-object roundtrip.
 *
 * Idempotent: each table is created only when absent. Purely additive —
 * no existing table is touched.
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
 * @spec openspec/specs/integration-leaf-foundation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the case-token and analytics-series tables.
 *
 * @spec openspec/specs/integration-leaf-foundation/spec.md
 */
class Version1Date20260615000000 extends SimpleMigrationStep {
	/**
	 * The tables this migration creates, with their columns and indexes.
	 */
	private const TABLES_FILE = __DIR__ . '/case-token-and-analytics-tables.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/integration-leaf-foundation/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each table is created only when it is missing, and reported when it is.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === false) {
				$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
				$blueprint->createIn(schema: $schema, tableName: $tableName);
				$output->info("Created $tableName table");
			}
		}

		return $schema;
	}//end changeSchema()
}//end class
