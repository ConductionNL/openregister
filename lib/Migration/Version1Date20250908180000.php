<?php

/**
 * OpenRegister Updated Column Enhancement Migration
 *
 * This migration modifies the 'updated' column to automatically update timestamps
 * on row modifications, enabling precise tracking of created vs updated objects
 * during bulk import operations.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to enhance updated column for precise create/update tracking
 *
 * This migration modifies the database schema to enable precise distinction
 * between created and updated objects during bulk operations by ensuring:
 * - created: Set only on INSERT (never changes)
 * - updated: Set on INSERT and automatically updated on every UPDATE
 */
class Version1Date20250908180000 extends SimpleMigrationStep {
	/**
	 * Makes the updated column auto-update on row changes (MySQL / MariaDB syntax).
	 */
	private const ALTER_SQL = 'ALTER TABLE `oc_openregister_objects`
                    MODIFY COLUMN `updated` datetime NOT NULL
                    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP';

	/**
	 * The lines reported once the updated column auto-updates.
	 */
	private const SUCCESS_LINES = [
		'✅ Updated column now auto-updates on row modifications',
		'🎯 This enables precise create vs update tracking:',
		'   • created = updated → Object was just created (INSERT)',
		'   • created ≠ updated → Object was updated (UPDATE)',
		'🚀 Bulk imports can now distinguish creates vs updates per-object!',
	];

	/**
	 * The lines reported after the failure itself when the column could not be changed.
	 */
	private const FAILURE_LINES = [
		'⚠️  This may prevent precise create/update tracking',
		'💡 Manual SQL fix: See migration docs for ALTER TABLE command',
	];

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
	 * Enhance updated column with ON UPDATE CURRENT_TIMESTAMP
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Get schema wrapper instance from closure (validation only).
		$schema = $schemaClosure();

		// This migration requires raw SQL as Nextcloud's schema wrapper doesn't.
		// Support the ON UPDATE CURRENT_TIMESTAMP syntax directly.
		$output->info(message: '🔧 This migration requires manual SQL execution for ON UPDATE functionality');
		$output->info(message: 'ℹ️  Nextcloud schema wrapper has limited support for MySQL-specific timestamp features');

		// No schema changes via wrapper - will use postSchemaChange.
		return $schema;
	}//end changeSchema()

	/**
	 * Execute raw SQL to modify updated column behavior
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '🔧 Modifying updated column to auto-update on row changes...');

		try {
			// Modify the updated column to include ON UPDATE CURRENT_TIMESTAMP.
			$this->connection->executeStatement(self::ALTER_SQL);
			$lines = self::SUCCESS_LINES;
		} catch (\Exception $e) {
			$lines = array_merge(['❌ Failed to modify updated column: ' . $e->getMessage()], self::FAILURE_LINES);
		}

		foreach ($lines as $line) {
			$output->info(message: $line);
		}
	}//end postSchemaChange()
}//end class
