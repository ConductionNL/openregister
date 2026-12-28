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
	 * @param Table $source  The live audit table.
	 * @param Table $archive The new, empty archive table.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Type::lookupName is DBAL's way to name a column's type
	 */
	public static function mirror(Table $source, Table $archive): void {
		foreach ($source->getColumns() as $column) {
			$archive->addColumn(
				$column->getName(),
				Type::lookupName($column->getType()),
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
}//end class
