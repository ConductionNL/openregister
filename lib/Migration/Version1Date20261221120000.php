<?php

/**
 * Adds the `slug` and `configuration` columns to `openregister_flows`.
 *
 * `slug` is the flow's portable name, unique per organisation and app, so an
 * import on another instance can find the flow when its uuid is taken there.
 * `configuration` names the configuration or package the flow belongs to, so
 * an export can select a configuration's flows by membership.
 *
 * Both nullable, no backfill: a flow without a slug gets one on its next save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Adds the flow identity columns and their indexes.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
class Version1Date20261221120000 extends TargetedMigrationStep {

	private const TABLE = 'openregister_flows';

	/**
	 * The string columns added when missing, in order, with their lengths.
	 *
	 * @var array<string, int>
	 */
	private const COLUMN_LENGTHS = ['slug' => 128, 'configuration' => 255];

	/**
	 * Add the columns and indexes that are missing.
	 *
	 * @param IOutput $output        Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array   $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === false) {
			$output->info(self::TABLE . ' does not exist yet; nothing to alter.');
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		$this->addMissingColumns(table: $table);
		$this->addMissingIndexes(table: $table);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the slug and configuration columns the table lacks.
	 *
	 * @param mixed $table The flows table.
	 *
	 * @return void
	 */
	private function addMissingColumns(mixed $table): void {
		foreach (self::COLUMN_LENGTHS as $column => $length) {
			if ($table->hasColumn($column) === false) {
				$table->addColumn($column, Types::STRING, ['notnull' => false, 'length' => $length, 'default' => null]);
			}
		}
	}//end addMissingColumns()

	/**
	 * Add the indexes the table lacks: the unique slug per organisation and app, and the configuration lookup.
	 *
	 * @param mixed $table The flows table.
	 *
	 * @return void
	 */
	private function addMissingIndexes(mixed $table): void {
		if ($table->hasIndex('or_flows_org_app_slug') === false) {
			$table->addUniqueIndex(['organisation', 'app', 'slug'], 'or_flows_org_app_slug');
		}

		if ($table->hasIndex('or_flows_configuration') === false) {
			$table->addIndex(['configuration'], 'or_flows_configuration');
		}
	}//end addMissingIndexes()
}//end class
