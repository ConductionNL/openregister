<?php

/**
 * OpenRegister RegisterSchemaObjectCounter
 *
 * Counts each schema's objects in a register from the schemas' magic tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\CatalogueScope;
use OCA\OpenRegister\Db\Schema;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Per-schema object counts for a register, in one UNION query.
 *
 * Moved out of RegisterService so the register facade stays under the phpmd
 * coupling limit; RegisterService::getSchemaObjectCounts() delegates here.
 * The log lines keep their `[RegisterService]` prefix, so existing log
 * searches still find them.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
class RegisterSchemaObjectCounter {

	/**
	 * The count columns every per-schema stats entry carries, in order.
	 *
	 * @var array<int, string>
	 */
	private const COUNT_FIELDS = ['total', 'deleted', 'invalid', 'locked', 'size'];

	/**
	 * Every magic table that exists, as a name => true lookup. Null until first read.
	 *
	 * Populated once per instance by {@see magicTableExists()}.
	 *
	 * @var array<string, true>|null
	 */
	private ?array $magicTableNames = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The connection the count queries run on.
	 * @param LoggerInterface $logger Logger for progress and failures.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get object counts per schema for a register using optimized SQL
	 *
	 * This method builds a single SQL query that counts objects for each schema
	 * from their magic tables.
	 *
	 * @param int $registerId The register ID to get counts for
	 * @param array $schemas Array of schema objects with their configurations
	 *
	 * @return array<int, array{total: int}> Associative array mapping schema IDs to counts
	 *
	 * @psalm-return array<int, array{total: int}>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function count(int $registerId, array $schemas): array {
		if (empty($schemas) === true) {
			return [];
		}

		$tally = new SchemaObjectTally(registerId: $registerId);
		try {
			$this->countSchemaObjects(tally: $tally, schemas: $schemas);
		} catch (\Exception $e) {
			// Log the error but don't fail: the counts gathered so far are returned.
			$this->logCountFailure(e: $e);
		}

		return $tally->result;
	}//end count()

	/**
	 * Fill `$result` with the counts of every schema, as far as it gets before a failure.
	 *
	 * @param SchemaObjectTally $tally   The register counted, and the counts filled in place.
	 * @param array             $schemas The schemas, in any accepted shape.
	 *
	 * @return void
	 */
	private function countSchemaObjects(SchemaObjectTally $tally, array $schemas): void {
		$registerId  = $tally->registerId;
		$schemaCount = count($schemas);
		$this->logger->debug(
			message: "[RegisterService] GetSchemaObjectCounts: Processing $schemaCount schemas for register $registerId",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		$unionQueries = $this->schemaCountQueries(tally: $tally, schemas: $schemas);
		if (empty($unionQueries) === true) {
			return;
		}

		$this->runCountQueries(unionQueries: $unionQueries, result: $tally->result);
	}//end countSchemaObjects()

	/**
	 * The count query of every schema whose magic table exists; missing tables count zero.
	 *
	 * @param SchemaObjectTally $tally   The register counted; missing tables count zero in it.
	 * @param array             $schemas The schemas, in any accepted shape.
	 *
	 * @return array<int, string> The SELECTs to union.
	 */
	private function schemaCountQueries(SchemaObjectTally $tally, array $schemas): array {
		$schemaIdFormat = $this->schemaIdSqlFormat();
		$unionQueries   = [];
		foreach ($schemas as $schema) {
			$schemaId = $this->countableSchemaId(tally: $tally, schema: $schema);
			if ($schemaId !== null) {
				$unionQueries[] = $this->schemaCountSql(
					schemaIdExpr: sprintf($schemaIdFormat, $schemaId),
					tableName: $tally->tableName(schemaId: $schemaId)
				);
			}
		}

		return $unionQueries;
	}//end schemaCountQueries()

	/**
	 * The id of one schema whose magic table exists, or null when it has no id or no magic table.
	 *
	 * @param SchemaObjectTally $tally  The register counted; a missing table counts zero in it.
	 * @param mixed             $schema The schema in any accepted shape.
	 *
	 * @return mixed The schema id to count, or null.
	 */
	private function countableSchemaId(SchemaObjectTally $tally, mixed $schema): mixed {
		$schemaId = $this->schemaIdOf(schema: $schema);
		if ($schemaId === null) {
			$this->warnSchemaWithoutId();
			return null;
		}

		if ($this->magicTableExists(tableName: $tally->tableName(schemaId: $schemaId)) !== true) {
			$tally->result[$schemaId] = $this->getZeroCountStats();
			return null;
		}

		return $schemaId;
	}//end countableSchemaId()

	/**
	 * Log a schema that carries no id.
	 *
	 * @return void
	 */
	private function warnSchemaWithoutId(): void {
		$this->logger->warning(
			message: '[RegisterService] Schema without ID found, skipping',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnSchemaWithoutId()

	/**
	 * Run the unioned count queries and store each schema's counts.
	 *
	 * Raw SQL: QueryBuilder cannot compose a UNION ALL across an arbitrary
	 * number of dynamically-named magic tables (one per schema/register pair).
	 *
	 * @param array<int, string>                   $unionQueries The SELECTs to union.
	 * @param array<array-key, array<string, int>> $result       Schema id to counts, filled in place.
	 *
	 * @return void
	 */
	private function runCountQueries(array $unionQueries, array &$result): void {
		$sql = implode(' UNION ALL ', $unionQueries);
		$this->logger->debug(
			message: '[RegisterService] Schema object counts SQL: ' . $sql,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		$stmt = $this->db->prepare($sql);
		$stmt->execute();
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$result[(int)$row['schema_id']] = $this->getZeroCountStats(row: $row);
		}

		$stmt->closeCursor();
	}//end runCountQueries()

	/**
	 * Log a failed count run, with its stack trace.
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return void
	 */
	private function logCountFailure(\Exception $e): void {
		$this->logger->error(
			message: '[RegisterService] Error getting schema object counts: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		$this->logger->error(
			message: '[RegisterService] Stack trace: ' . $e->getTraceAsString(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logCountFailure()

	/**
	 * The sprintf format that renders a schema id as text in SQL.
	 *
	 * PostgreSQL uses `::text`, MariaDB/MySQL need CAST AS CHAR (as lib/Db/MagicMapper.php does).
	 * get_debug_type() is null-safe: a mocked IDBConnection returns null for the platform.
	 *
	 * @return string The format, with one %s for the id.
	 */
	private function schemaIdSqlFormat(): string {
		$platform = $this->db->getDatabasePlatform();
		if (stripos(get_debug_type($platform), 'PostgreSQL') !== false) {
			return '%s::text';
		}

		return 'CAST(%s AS CHAR)';
	}//end schemaIdSqlFormat()

	/**
	 * The id of a schema given as a Schema entity, an array with an `id`, or a numeric id.
	 *
	 * Schemas arrive hydrated (the `_extend[]=schemas` + `@self.stats` path), as plain
	 * arrays, or as scalar ids.
	 *
	 * @param mixed $schema The schema in any of those shapes.
	 *
	 * @return mixed The id, or null when it has none.
	 */
	private function schemaIdOf(mixed $schema): mixed {
		if ($schema instanceof Schema) {
			return $schema->getId();
		}

		if (is_array($schema) === true) {
			return $schema['id'] ?? null;
		}

		if (is_numeric($schema) === true) {
			return (int)$schema;
		}

		return null;
	}//end schemaIdOf()

	/**
	 * The count query for one schema's magic table.
	 *
	 * @param string $schemaIdExpr SQL expression for the schema id as text.
	 * @param string $tableName    The unprefixed magic table name.
	 *
	 * @return string The SELECT returning schema_id, total, deleted, invalid, locked and size.
	 */
	private function schemaCountSql(string $schemaIdExpr, string $tableName): string {
		$quotedTableName = $this->db->getQueryBuilder()->getTableName($tableName);
		return "
                    SELECT
                        {$schemaIdExpr} as schema_id,
                        COUNT(*) as total,
                        COUNT(CASE WHEN _deleted IS NOT NULL THEN 1 END) as deleted,
                        0 as invalid,
                        0 as locked,
                        0 as size
                    FROM {$quotedTableName}
                ";
	}//end schemaCountSql()

	/**
	 * Whether a magic table exists, answered from a single cached catalog read.
	 *
	 * IDBConnection::tableExists() looks cheap and is not: it goes to Doctrine's schema
	 * manager, which re-reads `information_schema.tables` on EVERY call. Called once per
	 * schema inside getSchemaObjectCounts()'s loop, that is one full catalog scan per
	 * schema — on a dev instance with 76 registers / 1,231 schemas / 1,960 magic tables
	 * it made `GET /api/registers?_extend[]=schemas&_extend[]=@self.stats` take **76
	 * seconds**, ~90% of it inside that one introspection query. The same call without
	 * the extend took 0.9s.
	 *
	 * So read the catalog ONCE and answer from memory. The cache is per-request (the
	 * service is request-scoped), which is the right lifetime: a magic table created by
	 * a concurrent request is irrelevant to a stats snapshot already in flight, and a
	 * table created by THIS request goes through MagicMapper, not here.
	 *
	 * @param string $tableName The unprefixed magic table name (`openregister_table_1_2`).
	 *
	 * @return bool True when the table exists.
	 *
	 * @spec exclude performance cache over information_schema; behaviour identical to tableExists()
	 */
	private function magicTableExists(string $tableName): bool {
		if ($this->magicTableNames === null) {
			try {
				$this->loadMagicTableNames();
			} catch (\Throwable $e) {
				return $this->tableExistsAfterCatalogFailure(tableName: $tableName, e: $e);
			}
		}

		return isset($this->magicTableNames[$tableName]);
	}//end magicTableExists()

	/**
	 * Read every magic table name from the catalog into the per-request lookup.
	 *
	 * Match on the `openregister_table_` marker itself, NOT on a computed
	 * prefix. The obvious `getQueryBuilder()->getTableName('')` returns the
	 * literal `*PREFIX*` placeholder — it is only resolved to the real prefix
	 * (`oc_`) when a query is EXECUTED through the NC DB layer, which a raw
	 * information_schema string never is. Building the LIKE from that
	 * placeholder matched zero tables, so every schema was reported as having
	 * zero objects. Anchoring on the marker sidesteps the prefix completely:
	 * the caller passes `openregister_table_R_S`, which is exactly the suffix
	 * we key on.
	 *
	 * @return void
	 */
	private function loadMagicTableNames(): void {
		$this->magicTableNames = [];

		$sql  = 'SELECT table_name FROM information_schema.tables';
		$sql .= ' WHERE table_name LIKE :pattern AND ' . (new CatalogueScope(db: $this->db))->condition();

		$stmt = $this->db->prepare($sql);
		$stmt->bindValue('pattern', '%openregister\_table\_%');
		$stmt->execute();
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$this->rememberMagicTable(name: (string)($row['table_name'] ?? ''));
		}

		$stmt->closeCursor();
	}//end loadMagicTableNames()

	/**
	 * Add one catalog table name to the lookup, keyed from the marker onwards.
	 *
	 * Key on the unprefixed marker onwards, so callers need not know the
	 * prefix: `oc_openregister_table_1_2` => `openregister_table_1_2`.
	 *
	 * @param string $name The catalog table name.
	 *
	 * @return void
	 */
	private function rememberMagicTable(string $name): void {
		if ($name === '') {
			return;
		}

		$pos = strpos($name, 'openregister_table_');
		if ($pos !== false) {
			$this->magicTableNames[substr($name, $pos)] = true;
		}
	}//end rememberMagicTable()

	/**
	 * Answer one table check directly after the catalog read failed.
	 *
	 * A failed catalog read must not become "no tables exist" — that would
	 * silently report every schema as having zero objects. Fall back to the
	 * slow-but-correct per-table check for the rest of this request. Catch
	 * \Throwable, not just \Exception: a stats read is not worth a fatal if
	 * the platform's query builder is unavailable.
	 *
	 * @param string     $tableName The unprefixed magic table name.
	 * @param \Throwable $e         Why the catalog read failed.
	 *
	 * @return bool True when the table exists.
	 */
	private function tableExistsAfterCatalogFailure(string $tableName, \Throwable $e): bool {
		$this->logger->warning(
			message: '[RegisterService] Could not list magic tables, falling back to per-table checks: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		$this->magicTableNames = null;

		return $this->db->tableExists($tableName);
	}//end tableExistsAfterCatalogFailure()

	/**
	 * Get a zero-initialized count stats array, optionally populated from a database row.
	 *
	 * @param array|null $row Optional database result row to extract counts from.
	 *
	 * @return array{total: int, deleted: int, invalid: int, locked: int, size: int}
	 */
	private function getZeroCountStats(?array $row = null): array {
		if ($row === null) {
			$row = array_fill_keys(self::COUNT_FIELDS, 0);
		}

		$stats = [];
		foreach (self::COUNT_FIELDS as $field) {
			$stats[$field] = (int)$row[$field];
		}

		return $stats;
	}//end getZeroCountStats()
}//end class
