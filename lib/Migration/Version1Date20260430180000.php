<?php

/**
 * Migration adding `register_id`, `schema_id`, `object_uuid` columns to
 * `oc_openregister_entity_relations`.
 *
 * The pre-existing relation table only stored `object_id` (a plain
 * bigint pointing at a magic-table row). Magic-table sequences are
 * scoped per-table (each register/schema combo has its own table),
 * so the same `object_id` can collide across tables — DSAR composition
 * (`DsarService::findObjectsFor` / `eraseObjectsFor`)
 * couldn't reliably resolve the int back to a single concrete object.
 *
 * Adding `register_id` + `schema_id` + `object_uuid` makes the lookup
 * deterministic. The new columns are nullable so existing rows
 * (predating this migration) keep loading; new rows written by
 * `EntityRecognitionHandler` will populate them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds disambiguating columns to entity_relations.
 */
class Version1Date20260430180000 extends SimpleMigrationStep {
	/**
	 * The nullable 64-character columns added where missing, in order.
	 */
	private const COLUMNS = ['register_id', 'schema_id', 'object_uuid'];

	/**
	 * The indexes added where missing, in order: name => columns.
	 */
	private const INDEXES = [
		'idx_relations_register_schema' => ['register_id', 'schema_id'],
		'idx_relations_object_uuid'     => ['object_uuid'],
	];

	/**
	 * Add register_id + schema_id + object_uuid + indexes when missing.
	 *
	 * @param IOutput $output Migration output sink.
	 * @param Closure $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array $options Migration options (unused).
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_entity_relations') === false) {
			return $schema;
		}

		$this->addMissingColumns(schema: $schema);
		$this->addMissingIndexes(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the register, schema and object columns the relations table does not have yet, in order.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addMissingColumns(ISchemaWrapper $schema): void {
		$table = $schema->getTable(tableName: 'openregister_entity_relations');
		foreach (self::COLUMNS as $name) {
			if ($table->hasColumn(name: $name) === false) {
				$table->addColumn(name: $name, typeName: Types::STRING, options: ['notnull' => false, 'length' => 64]);
			}
		}
	}//end addMissingColumns()

	/**
	 * Add the indexes the relations table does not have yet, in order.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addMissingIndexes(ISchemaWrapper $schema): void {
		$table = $schema->getTable(tableName: 'openregister_entity_relations');
		foreach (self::INDEXES as $index => $columns) {
			if ($table->hasIndex(name: $index) === false) {
				$table->addIndex(columnNames: $columns, indexName: $index);
			}
		}
	}//end addMissingIndexes()
}//end class
