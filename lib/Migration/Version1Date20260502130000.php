<?php

/**
 * Migration creating the `openregister_files` table.
 *
 * The table holds the OR-side metadata that wraps each Nextcloud
 * filecache row: description, category, labels (file-actions metadata
 * enrichment), locked_by/locked_at/lock_expires (file locking when
 * operators want DB-backed locks instead of cache-backed), and
 * download_count (audit + analytics counter).
 *
 * Foundational fix: `Version1Date20260325120000` was authored against
 * an `openregister_files` table that no migration had ever created;
 * the migration ran as a no-op ("Table openregister_files does not
 * exist, skipping migration"). This change creates the table so that
 * migration's add-column passes can run, and any future read/write
 * paths on description / category / labels / download_count have
 * something to persist against.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the `openregister_files` table with the file-actions
 * metadata columns so existing add-column migrations + future read
 * paths have a real table to operate on.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-file-update-guards-locks-preserves-object-tags-and-persists-or-side-metadata-separately
 */
class Version1Date20260502130000 extends SimpleMigrationStep {
	/**
	 * The file that describes the files table: its columns in order, the unique file id index and the category and
	 * locked-by indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/files-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-file-update-guards-locks-preserves-object-tags-and-persists-or-side-metadata-separately
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_files') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_files'
		);

		return $schema;
	}//end changeSchema()
}//end class
