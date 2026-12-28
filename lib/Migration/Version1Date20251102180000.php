<?php

/**
 * OpenRegister Migration Version1Date20251102180000
 *
 * OpenRegister Organisation Groups Migration.
 *
 * This migration renames the 'roles' column to 'groups' in the organisations table
 * to maintain naming consistency with applications.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to rename roles column to groups in organisations table
 *
 * Renames the roles column to groups for naming consistency with applications.
 * Both applications and organisations now use 'groups' to store arrays of Nextcloud group IDs.
 */
class Version1Date20251102180000 extends SimpleMigrationStep {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection
	 */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}//end __construct()

	/**
	 * Pre-schema change: Copy data before modifying structure
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		$output->info(message: '🔧 Preparing to rename roles to groups in organisations table...');

		if ($schema->hasTable('openregister_organisations') === true) {
			$table = $schema->getTable('openregister_organisations');

			// Only proceed if we have roles column and don't have groups column yet.
			if ($table->hasColumn('roles') === true && $table->hasColumn('groups') === false) {
				$output->info(message: '   ✓ Ready to migrate roles column to groups');
			}
		}
	}//end preSchemaChange()

	/**
	 * Rename roles column to groups in organisations table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_organisations') === true) {
			$this->addGroupsColumn(table: $schema->getTable('openregister_organisations'), output: $output);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the groups column when the table still has roles and lacks groups; report when groups already exists.
	 *
	 * @param mixed   $table  The organisations table.
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function addGroupsColumn(mixed $table, IOutput $output): void {
		// Check if we need to do the migration.
		if ($table->hasColumn('roles') === true && $table->hasColumn('groups') === false) {
			// Add new groups column.
			$table->addColumn(
				'groups',
				Types::JSON,
				[
					'notnull' => false,
					// No default: MySQL refuses a literal default on a JSON column (#2727, #4311); the entity defaults it in PHP.
					'default' => null,
					'comment' => 'Array of Nextcloud group IDs that have access to this organisation',
				]
			);


			$output->info(message: '   ✓ Added groups column');
			return;
		}

		if ($table->hasColumn('groups') === true) {
			$output->info(message: '   ⚠️  Groups column already exists');
		}
	}//end addGroupsColumn()

	/**
	 * Perform post-schema change data migration
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_organisations') === false) {
			return;
		}

		$output->info(message: '📋 Migrating data from roles to groups...');

		try {
			// Copy data from roles to groups (only where groups is empty or null).
			$this->copyRolesToGroups(output: $output);
			$output->info(message: '✅ Migration completed successfully - organisations now use groups');
		} catch (\Exception $e) {
			$output->info('   ⚠️  Error during migration: ' . $e->getMessage());
		}//end try
	}//end postSchemaChange()

	/**
	 * Copy roles into groups where groups is empty, and report how many rows moved.
	 *
	 * Uses a try-catch in case the roles column no longer exists.
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function copyRolesToGroups(IOutput $output): void {
		try {
			// Update groups column from roles column where groups is empty or null.
			// Phpcs:ignore Generic.Files.LineLength.MaxExceeded -- SQL query must be on single line.
			$sql = 'UPDATE `*PREFIX*openregister_organisations` SET `groups` = `roles` WHERE (`groups` = \'[]\' OR `groups` IS NULL) AND `roles` IS NOT NULL';
			$result = $this->connection->executeUpdate($sql);

			if ($result > 0) {
				$output->info(message: "   ✓ Copied data from roles to groups for {$result} organisations");
			}

			if ($result === 0) {
				$output->info(message: '   ℹ️  No data to migrate (already migrated or roles column empty)');
			}
		} catch (\Exception $copyError) {
			// Roles column might not exist if migration already ran.
			$output->info(message: '   ℹ️  Data migration skipped (roles column may not exist)');
		}
	}//end copyRolesToGroups()
}//end class
