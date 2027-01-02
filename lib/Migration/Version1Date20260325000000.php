<?php

/**
 * Database migration to add `tmlo` column to the openregister_objects table.
 *
 * Adds a JSON column for storing TMLO (Toepassingsprofiel Metadatastandaard
 * Lokale Overheden) archival metadata on objects.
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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the `tmlo` JSON column to the openregister_objects table.
 *
 * This column stores TMLO-compliant archival metadata including:
 * classificatie, archiefnominatie, archiefactiedatum, archiefstatus,
 * bewaarTermijn, and vernietigingsCategorie.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260325000000 extends SimpleMigrationStep {
	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null The updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Get the schema wrapper from the closure.
		$schema = $schemaClosure();

		$tableName = 'openregister_objects';

		if ($schema->hasTable($tableName) === false) {
			$output->info("Table {$tableName} does not exist, skipping migration");
			return $schema;
		}

		$this->addTmloColumn(output: $output, table: $schema->getTable($tableName), tableName: $tableName);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the nullable `tmlo` text column unless the table already has it.
	 *
	 * No native type hint on $table: ISchemaWrapper returns Doctrine's Table before
	 * Nextcloud 35 and ITable from 35 on, and a hint for either is a TypeError on the other.
	 *
	 * @param IOutput      $output    Output for the migration process.
	 * @param ITable|Table $table     The objects table.
	 * @param string       $tableName The table's name, for the output lines.
	 *
	 * @return void
	 */
	private function addTmloColumn(IOutput $output, $table, string $tableName): void {
		if ($table->hasColumn('tmlo') === true) {
			$output->info("Column 'tmlo' already exists in {$tableName}, skipping");
			return;
		}

		$table->addColumn('tmlo', Types::TEXT, ['notnull' => false, 'default' => null]);
		$output->info("Added 'tmlo' column to {$tableName}");
	}//end addTmloColumn()
}//end class
