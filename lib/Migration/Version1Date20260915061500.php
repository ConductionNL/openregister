<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The favourites and object-view tables: a star and a look, both per user.
 *
 * Per-user, per-object state stored OUTSIDE the object, exactly as a watcher
 * and a read state are, so that starring an object or opening it writes no
 * audit entry and cuts no version on it. That is the whole reason these are
 * two tables and not two properties.
 *
 * Both carry a unique index on (user_id, object_uuid). For favourites that
 * makes starring idempotent. For views it is what makes "recent" a list of
 * objects rather than a log of openings: a second look refreshes one row, so
 * the hundred-row cap is a hundred DISTINCT objects and not one object read a
 * hundred times.
 *
 * `register` and `schema` ride along on both rows so a narrowed lens and a
 * purge by register stay a single statement, without joining the per-schema
 * object table.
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
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Creates the favourites table and the object-view history table.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class Version1Date20260915061500 extends TargetedMigrationStep {

	/**
	 * The file that describes the favourites and view history tables.
	 *
	 * The favourites table holds one star per (user, object): its unique index makes starring twice
	 * starring once, `or_fav_object` serves the cascade when an object is deleted, and
	 * `or_fav_user_scope` the narrowed `_favourite` lens (what has this user starred, here).
	 *
	 * The view history holds one row per (user, object), so the cap counts objects and not opens.
	 * `or_objview_object` serves the cascade on deletion. `viewed_at` is indexed with the user because
	 * that pair answers both questions the table exists for: order my recent objects, and find the
	 * oldest rows to drop when I pass the cap.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__ . '/favourite-and-view-tables.json';

	/**
	 * Create both tables when they are absent.
	 *
	 * Add-only: each table is created only when `hasTable()` says it is
	 * missing. Nothing existing is altered, renamed or dropped.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = $this->createMissingTables(schema: $schema);
		if ($changed === 0) {
			$output->info('favourites and recent: both tables already present, nothing to do');
			return $schema;
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Create each table of the file that the schema does not have yet.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return integer How many tables were created.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function createMissingTables(ISchemaWrapper $schema): int {
		$created = 0;
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$created++;
		}

		return $created;
	}//end createMissingTables()
}//end class
