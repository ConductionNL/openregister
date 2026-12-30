<?php

/**
 * Migration adding MCP tool-invocation audit fields to `openregister_audit_trails`.
 *
 * Adds `tool_id`, `params_digest`, and `result_summary` — three nullable
 * columns that let a single `AuditTrail` row also serve as the immutable,
 * hash-chained record of an MCP tool invocation (EU AI Act art.12/14),
 * reusing the existing `AuditHashService` hash chain unchanged. Ordinary
 * object-CRUD rows leave all three columns null.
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
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds nullable `tool_id`, `params_digest`, `result_summary` columns to the
 * `openregister_audit_trails` table.
 */
class Version1Date20260712130000 extends SimpleMigrationStep {
	/**
	 * The tool columns added to the audit trails table where missing: name => [type, options].
	 */
	private const COLUMNS = [
		'tool_id'        => [Types::STRING, ['notnull' => false, 'length' => 190]],
		'params_digest'  => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'result_summary' => [Types::JSON, ['notnull' => false]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_audit_trails') === false) {
			return $schema;
		}

		$added   = $this->addMissingColumns(schema: $schema);
		$indexed = $this->addToolIndex(schema: $schema);
		if ($added === false && $indexed === false) {
			return $schema;
		}

		$output->info('Added tool_id/params_digest/result_summary to openregister_audit_trails');

		return $schema;
	}//end changeSchema()

	/**
	 * Add the tool columns the audit trails table does not have yet, in order.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return bool Whether a column was added.
	 */
	private function addMissingColumns(ISchemaWrapper $schema): bool {
		$table   = $schema->getTable(tableName: 'openregister_audit_trails');
		$changed = false;
		foreach (self::COLUMNS as $name => [$type, $options]) {
			if ($table->hasColumn(name: $name) === false) {
				$table->addColumn(name: $name, typeName: $type, options: $options);
				$changed = true;
			}
		}

		return $changed;
	}//end addMissingColumns()

	/**
	 * Add the index on the tool column unless it is there.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return bool Whether the index was added.
	 */
	private function addToolIndex(ISchemaWrapper $schema): bool {
		$table = $schema->getTable(tableName: 'openregister_audit_trails');
		if ($table->hasIndex(name: 'idx_audit_trails_tool_id') === true) {
			return false;
		}

		$table->addIndex(
			columnNames: ['tool_id'],
			indexName: 'idx_audit_trails_tool_id'
		);
		return true;
	}//end addToolIndex()
}//end class
