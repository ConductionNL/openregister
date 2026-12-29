<?php

/**
 * Create the audit trail archive table.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;

/**
 * Adds `openregister_audit_trails_archive` with the live audit table's columns (design D-1).
 *
 * A row keeps its id when it moves to the archive, so the id is not generated here and a
 * unique primary key on it keeps a retried batch from inserting a row twice. Running this
 * again, once the table exists, changes nothing.
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */
class Version1Date20261228140000 extends TargetedMigrationStep {

	public const LIVE = 'openregister_audit_trails';

	public const ARCHIVE = 'openregister_audit_trails_archive';

	/**
	 * Create the archive table from the live table's columns.
	 *
	 * @param IOutput $output        Output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       Options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::LIVE) === false || $schema->hasTable(self::ARCHIVE) === true) {
			return $schema;
		}

		self::mirror(source: $schema->getTable(self::LIVE), archive: $schema->createTable(self::ARCHIVE));
		$output->info('Created ' . self::ARCHIVE . '.');

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Give the archive table every column of the live table, the id without autoincrement, keyed on id.
	 *
	 * No native type hint on the tables, deliberately: ISchemaWrapper hands out
	 * `Doctrine\DBAL\Schema\Table` on NC 32-34 and `OCP\DB\Schema\ITable` on NC 35,
	 * and ITable does not exist before 35, so a hint for either is a TypeError
	 * during the upgrade on the other half of the range (see Version1Date20260831120000).
	 *
	 * @param ITable|Table $source  The live audit table.
	 * @param ITable|Table $archive The new, empty archive table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public static function mirror($source, $archive): void {
		foreach ($source->getColumns() as $column) {
			$archive->addColumn(
				$column->getName(),
				self::typeOf(column: $column),
				[
					'notnull' => $column->getNotnull(),
					'default' => $column->getDefault(),
					'length' => $column->getLength(),
					'precision' => $column->getPrecision(),
					'scale' => $column->getScale(),
					'unsigned' => $column->getUnsigned(),
					'fixed' => $column->getFixed(),
					'autoincrement' => false,
				]
			);
		}

		$archive->setPrimaryKey(['id']);
		if ($archive->hasColumn('created') === true) {
			$archive->addIndex(['created'], 'or_audit_archive_created_idx');
		}
	}//end mirror()

	/**
	 * The column's type in the form the table's addColumn() takes.
	 *
	 * NC 35 hands out a ColumnType, which its addColumn() takes as it is; NC 32-34
	 * hand out a Doctrine Type object, whose addColumn() takes only the type's name.
	 *
	 * @param object $column The live column (OCP IColumn or Doctrine Column).
	 *
	 * @return mixed The ColumnType, or the Doctrine type name.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private static function typeOf(object $column): mixed {
		$type = $column->getType();
		if ($type instanceof Type) {
			return Type::getTypeRegistry()->lookupName($type);
		}

		return $type;
	}//end typeOf()
}//end class
