<?php

/**
 * Add the calculation moments table.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Creates `openregister_calculation_moments`: one row per object and subject, due when a temporal value crosses
 * (design D-4 of temporal-values-without-sweep).
 *
 * The subject is `calc:<name>` for a materialised step calculation or `rule:<key>` for a `calculatedChange` rule.
 * Running it again, once the table exists, changes nothing.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class Version1Date20261230120000 extends TargetedMigrationStep {

	public const TABLE = 'openregister_calculation_moments';

	public const DUE_INDEX = 'or_calcmoment_due_idx';

	public const SUBJECT_UNIQUE = 'or_calcmoment_subj_uq';

	/**
	 * Create the table when it is absent.
	 *
	 * @param IOutput $output        Output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       Options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === true) {
			return $schema;
		}

		self::define(table: $schema->createTable(self::TABLE));
		$output->info('Created ' . self::TABLE . '.');

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * The moment's columns: the object, its register and schema, the subject, when it is due and when it was armed.
	 *
	 * `due_at` is indexed for the worker's range scan; (`object_uuid`, `subject`) is unique, so re-arming replaces.
	 * Nextcloud versions differ in what `createTable()` returns, so both the OCP and the Doctrine table are taken.
	 *
	 * @param ITable|Table $table The new, empty table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public static function define(ITable|Table $table): void {
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('object_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('register_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('subject', Types::STRING, ['notnull' => true, 'length' => 191]);
		$table->addColumn('due_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('armed_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['due_at'], self::DUE_INDEX);
		$table->addUniqueIndex(['object_uuid', 'subject'], self::SUBJECT_UNIQUE);
	}//end define()
}//end class
