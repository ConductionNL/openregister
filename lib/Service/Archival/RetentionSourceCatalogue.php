<?php

/**
 * Every table a retention decision can be stored in, in scan order.
 *
 * Split out of RetentionRowScanner: finding the sources (the legacy blob table
 * and the per-schema magic tables) is a different job from paging them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Lists the tables a retention scan has to read.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class RetentionSourceCatalogue {

	/**
	 * The legacy blob table objects were stored in before magic tables.
	 */
	private const LEGACY_TABLE = 'openregister_objects';

	/**
	 * The legacy blob table as a source descriptor.
	 */
	private const LEGACY_SOURCE = [
		'table' => self::LEGACY_TABLE,
		'label' => self::LEGACY_TABLE,
		'select' => '*',
		'idColumn' => 'id',
		'retentionColumn' => 'retention',
		'legacy' => true,
		'register' => null,
		'schema' => null,
	];

	/**
	 * The magic tables' own id column.
	 *
	 * Magic tables prefix every metadata column with an underscore so a
	 * schema-declared property can never collide with one. `MagicMapper` keeps
	 * that prefix private, so the two columns this sweep needs are named here.
	 */
	private const MAGIC_ID_COLUMN = '_id';

	/**
	 * The magic tables' own retention column.
	 */
	private const MAGIC_RETENTION_COLUMN = '_retention';

	/**
	 * How many magic tables one "holds a retention row" probe asks about, as one UNION ALL.
	 *
	 * The same bound as MagicMapper's own row probe (UNION_ARM_BATCH_SIZE).
	 */
	private const HOLDING_PROBE_CHUNK = 50;

	/**
	 * Database connection for the retention probe.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * Register repository, used to enumerate pairs.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema repository, used to enumerate pairs.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Magic-table resolver.
	 *
	 * @var ObjectTablesInterface
	 */
	private readonly ObjectTablesInterface $objectTables;

	/**
	 * Constructor.
	 *
	 * @param RetentionScanStores $stores The database and the repositories the scan walks.
	 * @param LoggerInterface     $logger Logger for skipped sources.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		RetentionScanStores $stores,
		private readonly LoggerInterface $logger,
	) {
		$this->db = $stores->db;
		$this->registerMapper = $stores->catalog->registers();
		$this->schemaMapper = $stores->catalog->schemas();
		$this->objectTables = $stores->catalog->tables();
	}//end __construct()

	/**
	 * Every table a retention decision can be stored in, in scan order.
	 *
	 * The legacy blob table goes first: it is a single table, it is empty on a
	 * migrated install so it costs one query, and on an install that never
	 * started the blob migration it is the only place anything lives.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function sources(): array {
		return array_merge([self::LEGACY_SOURCE], $this->sourcesHoldingRetention(sources: $this->magicTableSources()));
	}//end sources()

	/**
	 * The magic sources that hold at least one retention row, in their scan order.
	 *
	 * Almost every magic table holds none, and paging one costs a query of its own. One
	 * `LIMIT 1` probe per table, as a UNION ALL per chunk of tables, says which hold one;
	 * the others would have contributed no row, so leaving them out changes nothing the
	 * scan answers. When the probe fails every source is kept, as before.
	 *
	 * @param array<int, array<string, mixed>> $sources The magic-table sources, in scan order.
	 *
	 * @return array<int, array<string, mixed>> The sources that hold a retention row.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 */
	private function sourcesHoldingRetention(array $sources): array {
		if (count($sources) < 2) {
			return $sources;
		}

		$holding = $this->probedPositions(sources: $sources);
		if ($holding === null) {
			return $sources;
		}

		return array_values(array_intersect_key($sources, $holding));
	}//end sourcesHoldingRetention()

	/**
	 * The positions, keyed, of the sources that hold a retention row; null when the probe fails.
	 *
	 * @param array<int, array<string, mixed>> $sources The magic-table sources, in scan order.
	 *
	 * @return array<int, bool>|null The holding positions, or null when every source must be kept.
	 */
	private function probedPositions(array $sources): ?array {
		try {
			return $this->holdingPositions(sources: $sources);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'[RetentionRowScanner] Retention probe failed, scanning every table: ' . $e->getMessage(),
				['app' => 'openregister']
			);
			return null;
		}
	}//end probedPositions()

	/**
	 * The positions, keyed, of the sources that hold a retention row.
	 *
	 * @param array<int, array<string, mixed>> $sources The magic-table sources, in scan order.
	 *
	 * @return array<int, bool> The holding positions.
	 *
	 * @throws \Throwable When the probe cannot be run.
	 */
	private function holdingPositions(array $sources): array {
		$holding = [];
		foreach (array_chunk($sources, self::HOLDING_PROBE_CHUNK, true) as $chunk) {
			foreach ($this->positionsHoldingRetention(chunk: $chunk) as $position) {
				$holding[$position] = true;
			}
		}

		return $holding;
	}//end holdingPositions()

	/**
	 * The positions, among the chunk's keys, of the tables that hold a retention row.
	 *
	 * @param array<int, array<string, mixed>> $chunk Magic-table sources keyed by their position.
	 *
	 * @return array<int, int> The positions.
	 *
	 * @throws \Throwable When the probe cannot be run.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 */
	private function positionsHoldingRetention(array $chunk): array {
		$stmt = $this->db->prepare($this->probeSql(chunk: $chunk));
		$stmt->execute();
		$positions = [];
		while (is_array($row = $stmt->fetch()) === true) {
			$positions[] = (int)$row['probe_index'];
		}

		$stmt->closeCursor();
		return $positions;
	}//end positionsHoldingRetention()

	/**
	 * The UNION ALL probe over a chunk of magic tables.
	 *
	 * @param array<int, array<string, mixed>> $chunk Magic-table sources keyed by their position.
	 *
	 * @return string The SQL.
	 */
	private function probeSql(array $chunk): string {
		$qb     = $this->db->getQueryBuilder();
		$column = $qb->getColumnName(self::MAGIC_RETENTION_COLUMN);
		$arms   = [];
		foreach ($chunk as $position => $source) {
			$arms[] = 'SELECT ' . (int)$position . ' AS probe_index FROM (SELECT 1 AS held FROM '
				. $qb->getTableName((string)$source['table']) . ' WHERE ' . $column . ' IS NOT NULL LIMIT 1) probe_' . (int)$position;
		}

		return implode(' UNION ALL ', $arms);
	}//end probeSql()

	/**
	 * Resolve one source per (register, schema) pair that has a magic table.
	 *
	 * A pair whose table has not been materialised is SKIPPED, not thrown on: a
	 * schema with no rows yet is an ordinary state, and one unmaterialised pair
	 * must not take down the sweep for every other pair in the install.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors, possibly empty.
	 */
	private function magicTableSources(): array {
		$sources   = [];
		$registers = $this->registers();
		$this->preloadSchemas(registers: $registers);

		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			// The first pair naming a table is the one scanned.
			foreach ($this->sourcesOfRegister(register: $register) as $source) {
				$sources[$source['table']] ??= $source;
			}
		}

		return array_values($sources);
	}//end magicTableSources()

	/**
	 * One read for every schema the registers name.
	 *
	 * A failing bulk read leaves each schema to its own find(): one unreadable
	 * schema skips its pair, it does not fail the whole scan.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return void
	 */
	private function preloadSchemas(array $registers): void {
		try {
			$this->schemaMapper->preloadFiltered(ids: self::schemaIdsOf(registers: $registers));
		} catch (Exception $e) {
			$this->logger->debug(
				'[RetentionRowScanner] Schema bulk read failed, reading each schema on its own: ' . $e->getMessage(),
				['app' => 'openregister']
			);
		}
	}//end preloadSchemas()

	/**
	 * The schema ids the registers name, each once.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private static function schemaIdsOf(array $registers): array {
		$ids = [];
		foreach ($registers as $register) {
			foreach (self::schemaIdsOfRegister(register: $register) as $schemaId) {
				$ids[$schemaId] = $schemaId;
			}
		}

		return array_values($ids);
	}//end schemaIdsOf()

	/**
	 * The numeric schema ids one register names; none when it is no register or cannot be read.
	 *
	 * @param mixed $register The register.
	 *
	 * @return array<int, int> The ids.
	 */
	private static function schemaIdsOfRegister(mixed $register): array {
		if (($register instanceof Register) === false) {
			return [];
		}

		try {
			$schemaIds = $register->getSchemas();
		} catch (\Throwable) {
			// The walk meets this register and handles it as before; the preload only skips it.
			return [];
		}

		return array_map('intval', array_filter($schemaIds, 'is_numeric'));
	}//end schemaIdsOfRegister()

	/**
	 * Every register, unscoped; none when they cannot be enumerated.
	 *
	 * @return array<int, mixed> The registers.
	 */
	private function registers(): array {
		try {
			return $this->registerMapper->findAll(_multitenancy: false);
		} catch (Exception $e) {
			$this->logger->warning(
				'[RetentionRowScanner] Could not enumerate registers for the retention scan: ' . $e->getMessage(),
				['app' => 'openregister', 'exception' => $e]
			);
			return [];
		}
	}//end registers()

	/**
	 * The magic-table sources of one register's schemas, in the register's order.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors.
	 */
	private function sourcesOfRegister(Register $register): array {
		$sources = [];
		foreach ($register->getSchemas() as $schemaId) {
			$source = $this->magicTableSource(register: $register, schemaId: $schemaId);
			if ($source !== null) {
				$sources[] = $source;
			}
		}

		return $sources;
	}//end sourcesOfRegister()

	/**
	 * One magic-table source descriptor, or null when the pair has no table.
	 *
	 * @param Register   $register The register the pair belongs to.
	 * @param string|int $schemaId The schema id as the register lists it.
	 *
	 * @return array<string, mixed>|null The descriptor, or null when unusable.
	 */
	private function magicTableSource(Register $register, string|int $schemaId): ?array {
		try {
			$schema = $this->schemaMapper->find((int)$schemaId);

			if ($this->objectTables->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
				return null;
			}

			$table = $this->objectTables->getTableNameForRegisterSchema(register: $register, schema: $schema);
		} catch (Exception $e) {
			$this->skipPair(pair: new RegisterSchemaRef(register: (string)$register->getId(), schema: $schemaId), error: $e);
			return null;
		}

		return $this->magicDescriptor(table: $table, pair: new RegisterSchema(register: $register, schema: $schema));
	}//end magicTableSource()

	/**
	 * Say that one (register, schema) pair is left out of the scan.
	 *
	 * @param RegisterSchemaRef $pair  The register id and the schema id that were skipped.
	 * @param Exception         $error Why.
	 *
	 * @return void
	 */
	private function skipPair(RegisterSchemaRef $pair, Exception $error): void {
		$this->logger->warning(
			sprintf(
				'[RetentionRowScanner] Skipping register #%s schema #%s in the retention scan: %s',
				(string)$pair->register,
				(string)$pair->schema,
				$error->getMessage()
			),
			['app' => 'openregister']
		);
	}//end skipPair()

	/**
	 * A magic table as a source descriptor.
	 *
	 * @param string         $table The magic table.
	 * @param RegisterSchema $pair  The register and schema it holds.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function magicDescriptor(string $table, RegisterSchema $pair): array {
		return [
			'table' => $table,
			'label' => $table,
			'select' => self::MAGIC_ID_COLUMN,
			'idColumn' => self::MAGIC_ID_COLUMN,
			'retentionColumn' => self::MAGIC_RETENTION_COLUMN,
			'legacy' => false,
			'register' => $pair->register,
			'schema' => $pair->schema,
		];
	}//end magicDescriptor()
}//end class
