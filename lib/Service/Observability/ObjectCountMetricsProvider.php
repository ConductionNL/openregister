<?php

/**
 * The live object count per register and schema, read from the magic tables.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-register-schema-and-object-count-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\Kernel\Contracts\Core\TableCatalogueInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;
use RuntimeException;

/**
 * Publishes `objects_total{register,schema}`.
 *
 * Objects live in one table per register and schema (`openregister_table_<register>_<schema>`),
 * so a count of the legacy `openregister_objects` blob table misses every object stored since
 * the move. This counts the rows of every magic table whose `_deleted` marker is unset, in
 * `UNION ALL` batches, adds the legacy rows that are not deleted, and drops the tables whose
 * register or schema no longer exists. Label values are the numeric register and schema ids.
 * A count that cannot be made publishes no samples, with a warning, never a false zero.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-register-schema-and-object-count-metrics
 */
class ObjectCountMetricsProvider implements IMetricsProvider {

	/**
	 * Magic tables counted per query.
	 *
	 * @var integer
	 */
	public const BATCH_SIZE = 100;

	/**
	 * A bare magic table name, with its register and schema id.
	 *
	 * @var string
	 */
	private const MAGIC_TABLE = '/^openregister_table_(\d+)_(\d+)$/';

	/**
	 * The legacy blob table.
	 *
	 * @var string
	 */
	private const LEGACY_TABLE = 'openregister_objects';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Reads the tables.
	 * @param IConfig         $config Holds the table prefix.
	 * @param LoggerInterface $logger Logs a count that failed.
	 * @param TableCatalogueInterface|null $sqliteCatalogue Lists the tables on SQLite, which has no information_schema.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
		private readonly ?TableCatalogueInterface $sqliteCatalogue=null,
	) {
	}//end __construct()

	/**
	 * The object count gauge.
	 *
	 * @return array<int, MetricSample>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-register-schema-and-object-count-metrics
	 */
	#[\Override]
	public function metrics(): array {
		return [
			new MetricSample(
				name: 'objects_total',
				type: 'gauge',
				help: 'Total objects by register and schema',
				samples: $this->samples()
			),
		];
	}//end metrics()

	/**
	 * One sample per register and schema that holds objects, ordered by register then schema.
	 *
	 * @return array<int, array{labels: array{register: string, schema: string}, value: int}>
	 */
	private function samples(): array {
		$read = $this->readCounts();
		if ($read === null) {
			return [];
		}

		[$registers, $schemas, $counts] = $read;
		$samples = [];
		foreach ($counts as $key => $count) {
			[$register, $schema] = explode('|', (string) $key);
			if (isset($registers[$register], $schemas[$schema]) === true && $count !== 0) {
				$samples[] = ['labels' => ['register' => $register, 'schema' => $schema], 'value' => $count];
			}
		}

		return $samples;
	}//end samples()

	/**
	 * The live register ids, the live schema ids and the summed magic and legacy counts, or null (with a warning) when any read failed.
	 *
	 * @return array{0: array<string, true>, 1: array<string, true>, 2: array<string, int>}|null
	 */
	private function readCounts(): ?array {
		try {
			$registers = $this->liveIds(table: 'openregister_registers');
			$schemas   = $this->liveIds(table: 'openregister_schemas');
			$counts    = self::summed(counts: $this->magicCounts(), more: $this->legacyCounts());
		} catch (Throwable $e) {
			$this->logger->warning('[Observability] object counts could not be read: '.$e->getMessage());
			return null;
		}

		ksort($counts, SORT_NATURAL);
		return [$registers, $schemas, $counts];
	}//end readCounts()

	/**
	 * Two keyed counts added together.
	 *
	 * @param array<string, int> $counts The first counts.
	 * @param array<string, int> $more   The counts to add.
	 *
	 * @return array<string, int>
	 */
	private static function summed(array $counts, array $more): array {
		foreach ($more as $key => $count) {
			$counts[$key] = ($counts[$key] ?? 0) + $count;
		}

		return $counts;
	}//end summed()

	/**
	 * The ids of a table's rows, as keys.
	 *
	 * @param string $table The registers or schemas table.
	 *
	 * @return array<string, true>
	 */
	private function liveIds(string $table): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($table);
		$result = $qb->executeQuery();
		$ids = [];
		while (($row = $result->fetch()) !== false) {
			$ids[(string) $row['id']] = true;
		}

		$result->closeCursor();
		return $ids;
	}//end liveIds()

	/**
	 * The live rows of every magic table, keyed `<register>|<schema>`.
	 *
	 * @return array<string, int>
	 */
	private function magicCounts(): array {
		$counts = [];
		foreach (array_chunk($this->magicTables(), self::BATCH_SIZE) as $batch) {
			$stmt   = $this->db->prepare(self::batchSql(batch: $batch));
			$result = $stmt->execute();
			foreach ($result->fetchAll() as $row) {
				$key = (string) $row['register_id'].'|'.(string) $row['schema_id'];
				$counts[$key] = ($counts[$key] ?? 0) + (int) $row['cnt'];
			}

			$result->closeCursor();
		}

		return $counts;
	}//end magicCounts()

	/**
	 * One `UNION ALL` query counting the live rows of each magic table in a batch.
	 *
	 * @param array<int, array{name: string, register: int, schema: int}> $batch The tables.
	 *
	 * @return string
	 */
	private static function batchSql(array $batch): string {
		$arms = array_map(
			static fn (array $table): string => sprintf(
				'SELECT %d AS register_id, %d AS schema_id, COUNT(*) AS cnt FROM %s WHERE _deleted IS NULL',
				$table['register'],
				$table['schema'],
				$table['name']
			),
			$batch
		);

		return implode(' UNION ALL ', $arms);
	}//end batchSql()

	/**
	 * The magic tables that exist, by their prefixed name, register and schema id.
	 *
	 * Only tables of the instance's own database are listed (CatalogueScope), and only a
	 * name matching `openregister_table_<digits>_<digits>` after the prefix is
	 * returned, so nothing but those characters and the configured prefix reaches the SQL.
	 *
	 * @return array<int, array{name: string, register: int, schema: int}>
	 *
	 * @throws \RuntimeException When the configured prefix is not a plain identifier.
	 */
	private function magicTables(): array {
		$prefix = $this->tablePrefix();
		$tables = [];
		foreach ($this->listedTables(prefix: $prefix) as $name) {
			$table = self::magicTable(name: $name, prefix: $prefix);
			if ($table !== null) {
				$tables[$table['name']] = $table;
			}
		}

		return array_values($tables);
	}//end magicTables()

	/**
	 * The names of this database's tables that start like a magic table.
	 *
	 * @param string $prefix The configured table prefix, a plain identifier.
	 *
	 * @return list<string>
	 */
	private function listedTables(string $prefix): array {
		if ($this->sqliteCatalogue !== null && $this->sqliteCatalogue->applies() === true) {
			return $this->sqliteCatalogue->tableNamesLike(pattern: $prefix.'openregister_table_%');
		}

		$stmt   = $this->db->prepare(
			'SELECT table_name FROM information_schema.tables WHERE table_name LIKE ? AND '.$this->catalogueScope()
		);
		$result = $stmt->execute([$prefix.'openregister_table_%']);
		$names  = array_map(
			static fn (mixed $row): string => (string) ($row['table_name'] ?? $row['TABLE_NAME'] ?? ''),
			$result->fetchAll()
		);
		$result->closeCursor();

		return array_values($names);
	}//end listedTables()

	/**
	 * The configured table prefix.
	 *
	 * @return string
	 *
	 * @throws \RuntimeException When the configured prefix is not a plain identifier.
	 */
	private function tablePrefix(): string {
		$prefix = (string) $this->config->getSystemValue('dbtableprefix', 'oc_');
		if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
			throw new RuntimeException('the table prefix is not a plain identifier');
		}

		return $prefix;
	}//end tablePrefix()

	/**
	 * A listed table as a magic table with its register and schema id, or null when the name is not one.
	 *
	 * @param string $name   The prefixed table name.
	 * @param string $prefix The configured table prefix.
	 *
	 * @return array{name: string, register: int, schema: int}|null
	 */
	private static function magicTable(string $name, string $prefix): ?array {
		if (str_starts_with($name, $prefix) === false
			|| preg_match(self::MAGIC_TABLE, substr($name, strlen($prefix)), $matches) !== 1
		) {
			return null;
		}

		return ['name' => $name, 'register' => (int) $matches[1], 'schema' => (int) $matches[2]];
	}//end magicTable()

	/**
	 * The rows of the legacy blob table that are not deleted, keyed `<register>|<schema>`.
	 *
	 * @return array<string, int>
	 */
	private function legacyCounts(): array {
		if ($this->db->tableExists(self::LEGACY_TABLE) === false) {
			return [];
		}

		$result = $this->legacyCountQuery()->executeQuery();
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$key = (string) $row['register'].'|'.(string) $row['schema'];
			$counts[$key] = ($counts[$key] ?? 0) + (int) $row['cnt'];
		}

		$result->closeCursor();
		return $counts;
	}//end legacyCounts()

	/**
	 * The query counting the legacy rows that are not deleted, per register and schema.
	 *
	 * @return IQueryBuilder
	 */
	private function legacyCountQuery(): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('register', 'schema')
			->selectAlias($qb->func()->count('*'), 'cnt')
			->from(self::LEGACY_TABLE)
			->where($qb->expr()->isNull('deleted'))
			->groupBy('register', 'schema');

		return $qb;
	}//end legacyCountQuery()

	/**
	 * Limit an information_schema query to this instance's own database, as Db\CatalogueScope does.
	 *
	 * Restated here so the Integrations area does not name the Core class.
	 *
	 * @return string The table_schema condition for the connection's platform.
	 */
	private function catalogueScope(): string {
		try {
			$postgres = ($this->db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform);
		} catch (Throwable) {
			// A connection that cannot name its platform fails on the query itself; the callers handle that.
			$postgres = false;
		}

		if ($postgres === true) {
			return 'table_schema = current_schema()';
		}

		return 'table_schema = DATABASE()';
	}//end catalogueScope()
}//end class
