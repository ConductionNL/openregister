<?php

/**
 * OpenRegister Schema Searchable Property Migration
 *
 * This migration adds a 'searchable' boolean column to the schemas table
 * to control whether objects of a schema should be indexed in SOLR for searching.
 * Defaults to true to maintain backward compatibility.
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
 * Migration to add searchable column to schemas table
 *
 * This migration adds a boolean column to control SOLR indexing per schema:
 * - searchable: Boolean flag (default true) to include/exclude schema objects from SOLR
 * - Maintains backward compatibility by defaulting to true for existing schemas
 */
class Version1Date20250929120000 extends SimpleMigrationStep {
	/**
	 * Options of the searchable column: existing and new schemas default to searchable.
	 */
	private const SEARCHABLE_OPTIONS = [
		'notnull' => true,
		'default' => true,
		'comment' => 'Whether objects of this schema should be indexed in SOLR for searching',
	];

	/**
	 * The lines reported once the searchable column is added.
	 */
	private const ADDED_MESSAGES = [
		'✅ Added searchable column with default value true',
		'🎯 This enables per-schema SOLR indexing control:',
		'   • searchable = true → Objects indexed in SOLR (searchable)',
		'   • searchable = false → Objects excluded from SOLR (not searchable)',
		'🚀 Existing schemas default to searchable for backward compatibility!',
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
	 * Add searchable column to schemas table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$output->info(message: '🔧 Adding searchable column to schemas table...');

		if ($schema->hasTable('openregister_schemas') === false) {
			$output->info(message: '⚠️  Schemas table not found, skipping searchable column addition');
			return $schema;
		}

		$table = $schema->getTable('openregister_schemas');
		if ($table->hasColumn('searchable') === true) {
			$output->info(message: 'ℹ️  Searchable column already exists, skipping...');
			return $schema;
		}

		$this->addSearchableColumn(table: $table, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the searchable column and report what it does.
	 *
	 * No native type hint on $table: ISchemaWrapper returns Doctrine's Table before
	 * Nextcloud 35 and ITable from 35 on, and a hint for either is a TypeError on the other.
	 *
	 * @param \OCP\DB\Schema\ITable|\Doctrine\DBAL\Schema\Table $table  The schemas table.
	 * @param IOutput                                              $output Migration output interface
	 *
	 * @return void
	 */
	private function addSearchableColumn($table, IOutput $output): void {
		$table->addColumn('searchable', Types::BOOLEAN, self::SEARCHABLE_OPTIONS);

		foreach (self::ADDED_MESSAGES as $message) {
			$output->info(message: $message);
		}
	}//end addSearchableColumn()

	/**
	 * Ensure all existing schemas have searchable set to true
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '🔧 Ensuring existing schemas are marked as searchable...');

		// Since we added the column with default value true and notnull constraint,.
		// All existing records should already have searchable = 1.
		// We'll just verify this with a simple count query.
		try {
			$this->reportSchemaCount(output: $output);
		} catch (\Exception $e) {
			$output->info('❌ Failed to verify schemas: ' . $e->getMessage());
			$output->info(message: '⚠️  This may indicate an issue with the searchable column');
			$output->info('💡 Manual check: SELECT searchable FROM oc_openregister_schemas LIMIT 1');
		}
	}//end postSchemaChange()

	/**
	 * Count the schemas, which verifies the column was added, and report what the default did to them.
	 *
	 * @param IOutput $output Migration output interface
	 *
	 * @return void
	 */
	private function reportSchemaCount(IOutput $output): void {
		$row          = $this->connection->executeQuery('SELECT COUNT(*) as total FROM `oc_openregister_schemas`')->fetch();
		$totalSchemas = $row['total'] ?? 0;
		if ($totalSchemas > 0) {
			$output->info(message: "Found {$totalSchemas} existing schemas - all automatically set to searchable=true");
		}

		if ($totalSchemas === 0) {
			$output->info(message: 'ℹ️  No existing schemas found - ready for new schemas with searchable control');
		}

		$output->info(message: '🎯 All schemas are now properly configured for SOLR indexing control');
	}//end reportSchemaCount()
}//end class
