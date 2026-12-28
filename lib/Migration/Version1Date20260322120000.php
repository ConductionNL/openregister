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
	 * The retention fields MariaDB/MySQL extract into indexed virtual columns: column name => expression.
	 */
	private const MARIADB_COLUMNS = [
		'retention_nominatie' => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefnominatie'))",
		'retention_status' => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefstatus'))",
		'retention_datum' => "JSON_UNQUOTE(JSON_EXTRACT(retention, '$.archiefactiedatum'))",
	];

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
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_objects') === false) {
			return;
		}

		$tableName = $this->config->getSystemValueString('dbtableprefix', 'oc_') . 'openregister_objects';
		match ($this->platformKind()) {
			'postgres' => $this->createPostgreSqlIndex(tableName: $tableName, output: $output),
			'mysql' => $this->createMariaDbIndexes(tableName: $tableName, output: $output),
			default => $output->info('Skipping retention JSON index: unsupported database platform'),
		};
	}//end postSchemaChange()

	/**
	 * Which kind of database this is, as far as this migration cares.
	 *
	 * @return string|null `postgres`, `mysql` (MariaDB or MySQL), or null for any other platform.
	 */
	private function platformKind(): ?string {
		$platformClass = get_class($this->connection->getDatabasePlatform());
		if (str_contains($platformClass, 'PostgreSQL') === true) {
			return 'postgres';
		}

		if (str_contains($platformClass, 'MariaDb') === true || str_contains($platformClass, 'MySQL') === true) {
			return 'mysql';
		}

		return null;
	}//end platformKind()

	/**
	 * Create a GIN index on PostgreSQL using jsonb cast.
	 *
	 * @param string $tableName Full table name with prefix
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createPostgreSqlIndex(string $tableName, IOutput $output): void {
		$indexName = 'idx_or_objects_retention_gin';
		$result    = $this->connection->executeQuery('SELECT 1 FROM pg_indexes WHERE indexname = :idx', ['idx' => $indexName]);
		if ($result->fetchOne() !== false) {
			$output->info("GIN index $indexName already exists");
			return;
		}

		// Nextcloud DBAL stores JSON columns as `json` (not `jsonb`),
		// so cast to jsonb before applying jsonb_path_ops.
		$this->connection->executeStatement("CREATE INDEX $indexName ON $tableName USING gin ((retention::jsonb) jsonb_path_ops)");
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
			$result = $this->connection->executeQuery(
				'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_NAME = :tbl AND COLUMN_NAME = :col',
				['tbl' => $tableName, 'col' => $colName]
			);
			if ($result->fetchOne() !== false) {
				$output->info("Virtual column $colName already exists");
				continue;
			}

			$this->addIndexedVirtualColumn(tableName: $tableName, column: [$colName, $expression]);
			$output->info("Created virtual column + index idx_or_obj_$colName on $tableName.$colName");
		}
	}//end createMariaDbIndexes()

	/**
	 * Add one virtual generated column and a btree index on it.
	 *
	 * @param string                $tableName Full table name with prefix
	 * @param array{string, string} $column    The column name and the expression it is generated from
	 *
	 * @return void
	 */
	private function addIndexedVirtualColumn(string $tableName, array $column): void {
		[$colName, $expression] = $column;
		$this->connection->executeStatement(
			"ALTER TABLE $tableName ADD COLUMN $colName VARCHAR(255) GENERATED ALWAYS AS ($expression) VIRTUAL"
		);
		$this->connection->executeStatement("CREATE INDEX idx_or_obj_$colName ON $tableName ($colName)");
	}//end addIndexedVirtualColumn()
}//end class
