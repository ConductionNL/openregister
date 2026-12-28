<?php

/**
 * Database migration to add indexed JSON access on retention field.
 *
 * Supports the retention-management feature: efficient querying of archival metadata
 * (archiefnominatie, archiefstatus, archiefactiedatum, legalHold) stored in the
 * retention JSON column of openregister_objects.
 *
 * PostgreSQL: GIN index with jsonb_path_ops (cast from json to jsonb).
 * MariaDB:    Virtual generated columns + btree indexes on key retention fields.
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
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds database-specific indexes on the retention JSON column.
 *
 * This enables performant filtering on retention.archiefnominatie, retention.archiefstatus,
 * retention.archiefactiedatum, and retention.legalHold.active used by the DestructionCheckJob
 * and retention API endpoints.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260322120000 extends SimpleMigrationStep {

	/**
	 * The retention fields MariaDB gets as indexed virtual columns: column name => generating expression.
	 */
	private const MARIADB_COLUMNS = [
		'retention_nominatie' => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefnominatie'))",
		'retention_status'    => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefstatus'))",
		'retention_datum'     => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefactiedatum'))",
	];
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection
	 * @param IConfig $config Nextcloud config
	 */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Apply database-specific JSON indexes after schema changes.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		if ($schemaClosure()->hasTable('openregister_objects') === false) {
			return;
		}

		$platform  = get_class($this->connection->getDatabasePlatform());
		if (str_contains($platform, 'PostgreSQL') === true) {
			$this->createPostgreSqlIndex(tableName: $this->objectsTable(), output: $output);
			return;
		}

		if (str_contains($platform, 'MariaDb') === true || str_contains($platform, 'MySQL') === true) {
			$this->createMariaDbIndexes(tableName: $this->objectsTable(), output: $output);
			return;
		}

		$output->info('Skipping retention JSON index: unsupported database platform');
	}//end postSchemaChange()

	/**
	 * The objects table's full name, with the instance's table prefix.
	 *
	 * @return string The prefixed table name.
	 */
	private function objectsTable(): string {
		return $this->config->getSystemValueString('dbtableprefix', 'oc_') . 'openregister_objects';
	}//end objectsTable()

	/**
	 * Create a GIN index on PostgreSQL using jsonb cast.
	 *
	 * @param string $tableName Full table name with prefix
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createPostgreSqlIndex(string $tableName, IOutput $output): void {
		$connection = $this->connection;
		$indexName  = 'idx_or_objects_retention_gin';

		$result = $connection->executeQuery('SELECT 1 FROM pg_indexes WHERE indexname = :idx', ['idx' => $indexName]);
		if ($result->fetchOne() !== false) {
			$output->info("GIN index $indexName already exists");
			return;
		}

		// Nextcloud DBAL stores JSON columns as `json` (not `jsonb`),
		// so cast to jsonb before applying jsonb_path_ops.
		$connection->executeStatement("CREATE INDEX $indexName ON $tableName USING gin ((retention::jsonb) jsonb_path_ops)");

		$output->info("Created GIN index $indexName on $tableName.retention");
	}//end createPostgreSqlIndex()

	/**
	 * Create virtual generated columns with btree indexes on MariaDB.
	 *
	 * MariaDB does not support GIN indexes, so we extract the most-queried
	 * retention fields into virtual columns and index those instead.
	 *
	 * @param string $tableName Full table name with prefix
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createMariaDbIndexes(string $tableName, IOutput $output): void {
		foreach (self::MARIADB_COLUMNS as $colName => $expression) {
			$output->info($this->addIndexedColumn(tableName: $tableName, column: ['name' => $colName, 'expression' => $expression]));
		}
	}//end createMariaDbIndexes()

	/**
	 * Add one virtual generated column and its btree index, unless the column exists already.
	 *
	 * @param string                $tableName Full table name with prefix
	 * @param array<string, string> $column    The column's `name` and its generating `expression`.
	 *
	 * @return string What was done, for the migration output.
	 */
	private function addIndexedColumn(string $tableName, array $column): string {
		[$colName, $expression] = [$column['name'], $column['expression']];
		$indexName = 'idx_or_obj_' . $colName;

		// Check if column already exists.
		$result = $this->connection->executeQuery(
			'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_NAME = :tbl AND COLUMN_NAME = :col',
			['tbl' => $tableName, 'col' => $colName]
		);
		if ($result->fetchOne() !== false) {
			return "Virtual column $colName already exists";
		}

		$this->connection->executeStatement("ALTER TABLE $tableName ADD COLUMN $colName VARCHAR(255) GENERATED ALWAYS AS ($expression) VIRTUAL");
		$this->connection->executeStatement("CREATE INDEX $indexName ON $tableName ($colName)");
		return "Created virtual column + index $indexName on $tableName.$colName";
	}//end addIndexedColumn()
}//end class
