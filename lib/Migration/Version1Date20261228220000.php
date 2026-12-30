<?php

/**
 * Add the per-photo EXIF cache table.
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
 * @spec openspec/changes/photos-exif-cache/specs/integration-photos/spec.md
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
 * Creates `openregister_photo_exif`: one row per photo file, with the etag it was read at (design D-1).
 *
 * Running it again, once the table exists, changes nothing.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class Version1Date20261228220000 extends TargetedMigrationStep {

	public const TABLE = 'openregister_photo_exif';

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
	 * The cache's columns: the file id (unique), the etag it was read at, the EXIF as JSON and when it was read.
	 *
	 * Nextcloud versions differ in what `createTable()` returns, so both the OCP and the Doctrine table are taken.
	 *
	 * @param ITable|Table $table The new, empty table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public static function define(ITable|Table $table): void {
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('exif_metadata', Types::TEXT, ['notnull' => false]);
		$table->addColumn('created', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['file_id'], 'or_photo_exif_file_uniq');
	}//end define()
}//end class
