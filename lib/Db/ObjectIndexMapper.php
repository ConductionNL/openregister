<?php

/**
 * Where every object lives: one narrow row per object across all magic tables.
 *
 * A bare identifier (a uuid, slug or uri with no register or schema) used to
 * be found by a `UNION ALL` over every magic table. On an instance with 2,728
 * tables that query cost seconds, and 86 % of it was planning, which no index
 * on the magic tables can touch. This table answers the same question with one
 * indexed probe: `(uuid, slug, uri) -> (register_id, schema_id)`.
 *
 * The writes on the magic tables keep it current (MagicMapper and the bulk
 * upsert call record()/forget()/markDeleted()). A maintenance write never
 * fails the object write it follows: a failure is logged and marks the index
 * incomplete, and while it is incomplete reads fall back to the scan until
 * ObjectIndexBackfill has rebuilt it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ObjectIndexInvalidatorInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and maintains the object index.
 *
 * One small surface on purpose: every write path of the magic tables calls it,
 * so the maintenance verbs live together.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class ObjectIndexMapper implements ObjectIndexInvalidatorInterface {
	/**
	 * The index table, unprefixed.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_object_index';

	/**
	 * App config key: '1' once every magic table is in the index.
	 *
	 * @var string
	 */
	public const COMPLETE_KEY = 'object_index_complete';

	/**
	 * App config key: '0' makes reads ignore the index (operator switch).
	 *
	 * @var string
	 */
	public const READS_KEY = 'object_index_reads';

	/**
	 * App config key: the last magic table the running backfill finished.
	 *
	 * @var string
	 */
	public const CURSOR_KEY = 'object_index_backfill_cursor';

	/**
	 * How many uuids go into one IN list.
	 *
	 * @var int
	 */
	private const IN_CHUNK = 500;

	/**
	 * The `_deleted` values that mean the row is not deleted.
	 *
	 * @var array<int, mixed>
	 */
	private const NOT_DELETED = [null, '', 'null', [], '[]'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db        The database.
	 * @param IAppConfig      $appConfig Holds the completeness flag and the backfill cursor.
	 * @param LoggerInterface $logger    Logs a maintenance failure.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register and schema ids a magic table is named after, or null for any other name.
	 *
	 * @param string $tableName The unprefixed table name.
	 *
	 * @return array{0: int, 1: int}|null The register id and the schema id.
	 */
	public static function tableIds(string $tableName): ?array {
		if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName, $matches) !== 1) {
			return null;
		}

		return [(int)$matches[1], (int)$matches[2]];
	}//end tableIds()

	/**
	 * Whether reads may trust the index: it is complete and not switched off.
	 *
	 * @return bool
	 */
	public function isReadable(): bool {
		try {
			return $this->appConfig->getValueString('openregister', self::COMPLETE_KEY, '0') === '1'
				&& $this->appConfig->getValueString('openregister', self::READS_KEY, '1') !== '0';
		} catch (Throwable $e) {
			return false;
		}
	}//end isReadable()

	/**
	 * Mark the index complete: from now on a miss means the object does not exist.
	 *
	 * @return void
	 */
	public function markComplete(): void {
		$this->appConfig->setValueString('openregister', self::COMPLETE_KEY, '1');
		$this->appConfig->deleteKey('openregister', self::CURSOR_KEY);
	}//end markComplete()

	/**
	 * Mark the index incomplete: reads fall back to the scan until the next backfill finishes.
	 *
	 * @param string $reason Why, for the log.
	 *
	 * @return void
	 */
	public function markIncomplete(string $reason): void {
		try {
			$this->appConfig->setValueString('openregister', self::COMPLETE_KEY, '0');
			$this->appConfig->deleteKey('openregister', self::CURSOR_KEY);
		} catch (Throwable $e) {
			$this->logger->error('[ObjectIndex] Could not mark the index incomplete: ' . $e->getMessage());
		}

		$this->logger->warning('[ObjectIndex] Index marked incomplete; bare-identifier reads scan until it is rebuilt.', ['reason' => $reason]);
	}//end markIncomplete()

	/**
	 * The backfill's cursor: the last magic table it finished, or '' at the start.
	 *
	 * @return string
	 */
	public function cursor(): string {
		return $this->appConfig->getValueString('openregister', self::CURSOR_KEY, '');
	}//end cursor()

	/**
	 * Move the backfill's cursor.
	 *
	 * @param string $tableName The last magic table the backfill finished.
	 *
	 * @return void
	 */
	public function setCursor(string $tableName): void {
		$this->appConfig->setValueString('openregister', self::CURSOR_KEY, $tableName);
	}//end setCursor()

	/**
	 * Record one written row of a magic table.
	 *
	 * @param string               $tableName The unprefixed magic table name.
	 * @param array<string, mixed> $row       The row as written; `_uuid`, `_slug`, `_uri` and `_deleted` are read.
	 *
	 * @return void
	 */
	public function record(string $tableName, array $row): void {
		$this->recordMany(tableName: $tableName, rows: [$row]);
	}//end record()

	/**
	 * Record written rows of one magic table.
	 *
	 * @param string                           $tableName The unprefixed magic table name.
	 * @param array<int, array<string, mixed>> $rows      The rows as written.
	 *
	 * @return void
	 */
	public function recordMany(string $tableName, array $rows): void {
		$ids = self::tableIds(tableName: $tableName);
		if ($ids === null || $rows === []) {
			return;
		}

		$this->guarded(what: 'record', work: fn () => $this->upsertRows(ids: $ids, rows: $rows));
	}//end recordMany()

	/**
	 * Upsert the index entry of every row that carries a uuid.
	 *
	 * @param array{0: int, 1: int}            $ids  The register and schema ids.
	 * @param array<int, array<string, mixed>> $rows The rows as written.
	 *
	 * @return void
	 */
	private function upsertRows(array $ids, array $rows): void {
		foreach ($rows as $row) {
			$uuid = self::rowUuid(row: $row);
			if ($uuid !== null) {
				$this->upsert(ids: $ids, uuid: $uuid, row: $row);
			}
		}
	}//end upsertRows()

	/**
	 * A written row's uuid, or null when it has none usable.
	 *
	 * @param array<string, mixed> $row The row as written.
	 *
	 * @return string|null
	 */
	private static function rowUuid(array $row): ?string {
		$uuid = $row['_uuid'] ?? null;
		if (is_scalar($uuid) === false || (string)$uuid === '') {
			return null;
		}

		return (string)$uuid;
	}//end rowUuid()

	/**
	 * Forget rows that were removed from a magic table.
	 *
	 * @param string   $tableName The unprefixed magic table name.
	 * @param string[] $uuids     The removed rows' uuids.
	 *
	 * @return void
	 */
	public function forget(string $tableName, array $uuids): void {
		$ids = self::tableIds(tableName: $tableName);
		if ($ids === null || $uuids === []) {
			return;
		}

		$this->guarded(
			what: 'forget',
			work: function () use ($ids, $uuids): void {
				foreach (array_chunk(array_values(array_map('strval', $uuids)), self::IN_CHUNK) as $chunk) {
					$qb = $this->db->getQueryBuilder();
					$qb->delete(self::TABLE);
					$this->whereRows(qb: $qb, ids: $ids, uuids: $chunk);
					$qb->executeStatement();
				}
			}
		);
	}//end forget()

	/**
	 * Mark rows of a magic table soft-deleted or restored.
	 *
	 * @param string   $tableName The unprefixed magic table name.
	 * @param string[] $uuids     The rows' uuids.
	 * @param bool     $deleted   True for deleted, false for restored.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Deleted and restored are the two states of one marker.
	 */
	public function markDeleted(string $tableName, array $uuids, bool $deleted=true): void {
		$ids = self::tableIds(tableName: $tableName);
		if ($ids === null || $uuids === []) {
			return;
		}

		$this->guarded(
			what: 'markDeleted',
			work: function () use ($ids, $uuids, $deleted): void {
				foreach (array_chunk(array_values(array_map('strval', $uuids)), self::IN_CHUNK) as $chunk) {
					$qb = $this->db->getQueryBuilder();
					$qb->update(self::TABLE)->set('deleted_at', $qb->createNamedParameter(self::deletedAt(deleted: $deleted)));
					$this->whereRows(qb: $qb, ids: $ids, uuids: $chunk);
					$qb->executeStatement();
				}
			}
		);
	}//end markDeleted()

	/**
	 * Change the slug of one row.
	 *
	 * @param string      $tableName The unprefixed magic table name.
	 * @param string      $uuid      The row's uuid.
	 * @param string|null $slug      The new slug.
	 *
	 * @return void
	 */
	public function setSlug(string $tableName, string $uuid, ?string $slug): void {
		$ids = self::tableIds(tableName: $tableName);
		if ($ids === null) {
			return;
		}

		$this->guarded(
			what: 'setSlug',
			work: function () use ($ids, $uuid, $slug): void {
				$qb = $this->db->getQueryBuilder();
				$qb->update(self::TABLE)->set('slug', $qb->createNamedParameter($slug));
				$this->whereRows(qb: $qb, ids: $ids, uuids: [$uuid]);
				$qb->executeStatement();
			}
		);
	}//end setSlug()

	/**
	 * Make the index hold exactly what one magic table holds now.
	 *
	 * Used by the backfill and after a write that changed rows by condition
	 * (a purge, a bulk delete): delete the table's index rows and copy them
	 * back from the table, in one transaction so a reader never sees the gap.
	 *
	 * @param string $tableName The unprefixed magic table name.
	 *
	 * @return int The number of rows the index now holds for the table.
	 *
	 * @throws Throwable When the copy fails; the transaction is rolled back.
	 */
	public function syncTable(string $tableName): int {
		$ids = self::tableIds(tableName: $tableName);
		if ($ids === null) {
			return 0;
		}

		$this->db->beginTransaction();
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->eq('register_id', $qb->createNamedParameter($ids[0], IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->eq('schema_id', $qb->createNamedParameter($ids[1], IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();

			// The table name passed the strict pattern above, so it is safe to embed.
			$copied = $this->db->executeStatement(
				'INSERT INTO *PREFIX*' . self::TABLE . ' (uuid, slug, uri, register_id, schema_id, deleted_at)'
				. ' SELECT _uuid, _slug, _uri, ?, ?, CASE WHEN _deleted IS NULL THEN NULL ELSE CURRENT_TIMESTAMP END'
				. ' FROM *PREFIX*' . $tableName . ' WHERE _uuid IS NOT NULL',
				[$ids[0], $ids[1]],
				[IQueryBuilder::PARAM_INT, IQueryBuilder::PARAM_INT]
			);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return (int)$copied;
	}//end syncTable()

	/**
	 * Re-copy a magic table after a write that changed rows by condition; never throws.
	 *
	 * @param string $tableName The unprefixed magic table name.
	 *
	 * @return void
	 */
	public function resync(string $tableName): void {
		if (self::tableIds(tableName: $tableName) === null) {
			return;
		}

		try {
			$this->syncTable(tableName: $tableName);
		} catch (Throwable $e) {
			$this->logger->error('[ObjectIndex] resync failed: ' . $e->getMessage(), ['table' => $tableName]);
			$this->markIncomplete(reason: 'resync of ' . $tableName . ' failed');
		}
	}//end resync()

	/**
	 * Delete the index rows of every table that is not in the list.
	 *
	 * @param string[] $tableNames The magic tables that exist, unprefixed.
	 *
	 * @return int The number of index rows deleted.
	 */
	public function pruneTablesExcept(array $tableNames): int {
		$keep = [];
		foreach ($tableNames as $tableName) {
			$ids = self::tableIds(tableName: (string)$tableName);
			if ($ids !== null) {
				$keep[$ids[0] . '_' . $ids[1]] = true;
			}
		}

		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct(['register_id', 'schema_id'])->from(self::TABLE);
		$result = $qb->executeQuery();
		$pairs  = $result->fetchAll();
		$result->closeCursor();

		$deleted = 0;
		foreach ($pairs as $pair) {
			$registerId = (int)$pair['register_id'];
			$schemaId   = (int)$pair['schema_id'];
			if (isset($keep[$registerId . '_' . $schemaId]) === true) {
				continue;
			}

			$delete = $this->db->getQueryBuilder();
			$delete->delete(self::TABLE)
				->where($delete->expr()->eq('register_id', $delete->createNamedParameter($registerId, IQueryBuilder::PARAM_INT)))
				->andWhere($delete->expr()->eq('schema_id', $delete->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)));
			$deleted += (int)$delete->executeStatement();
		}

		return $deleted;
	}//end pruneTablesExcept()

	/**
	 * The magic tables an identifier is indexed in, best match first.
	 *
	 * A uuid-only probe matches the uuid column. Otherwise the uuid and the
	 * slug are probed first (both indexed) and the uri only when they found
	 * nothing (the uri is unbounded text, like the magic tables' own column).
	 *
	 * @param string   $identifier      The uuid, slug or uri.
	 * @param bool     $includeDeleted  Whether a soft-deleted row counts.
	 * @param int|null $registerIdScope The register to stay inside, or null for every register.
	 * @param bool     $uuidOnly        Whether only the uuid may match.
	 *
	 * @return string[] Unprefixed magic table names, without duplicates.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the scan's uuid-only pass.
	 */
	public function locate(string $identifier, bool $includeDeleted, ?int $registerIdScope, bool $uuidOnly=false): array {
		$columns = [['uuid', 'slug'], ['uri']];
		if ($uuidOnly === true) {
			$columns = [['uuid']];
		}

		foreach ($columns as $set) {
			$tables = $this->locateIn(identifier: $identifier, columns: $set, includeDeleted: $includeDeleted, registerIdScope: $registerIdScope);
			if ($tables !== []) {
				return $tables;
			}
		}

		return [];
	}//end locate()

	/**
	 * The uuids of a batch lookup, grouped by the magic table the index places them in.
	 *
	 * Answers the same question as the batch scan's `_uuid IN (...)` union over
	 * every magic table, with one indexed probe per chunk of uuids.
	 *
	 * @param string[]       $uuids           The uuids.
	 * @param bool           $includeDeleted  Whether a soft-deleted row counts.
	 * @param int|null       $registerIdScope The register to stay inside, or null for every register.
	 * @param list<int>|null $schemaIdScope   The schemas to stay inside, or null for every schema.
	 *
	 * @return array<string, list<string>> The uuids by unprefixed magic table name.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
	 */
	public function locateUuids(array $uuids, bool $includeDeleted, ?int $registerIdScope, ?array $schemaIdScope=null): array {
		$byTable = [];
		foreach (array_chunk(array_values(array_unique($uuids)), self::IN_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('uuid', 'register_id', 'schema_id')->from(self::TABLE)
				->where($qb->expr()->in('uuid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			self::andWhereLive(qb: $qb, includeDeleted: $includeDeleted);
			self::andWhereRegister(qb: $qb, registerIdScope: $registerIdScope);
			self::andWhereSchemas(qb: $qb, schemaIdScope: $schemaIdScope);

			$result = $qb->executeQuery();
			$rows   = $result->fetchAll();
			$result->closeCursor();

			foreach ($rows as $row) {
				$byTable[self::tableOf(row: $row)][] = (string)$row['uuid'];
			}
		}

		return $byTable;
	}//end locateUuids()

	/**
	 * The magic tables whose index rows match the identifier in one of the columns.
	 *
	 * @param string   $identifier      The identifier.
	 * @param string[] $columns         The index columns to compare.
	 * @param bool     $includeDeleted  Whether a soft-deleted row counts.
	 * @param int|null $registerIdScope The register to stay inside.
	 *
	 * @return string[] Unprefixed magic table names.
	 */
	private function locateIn(string $identifier, array $columns, bool $includeDeleted, ?int $registerIdScope): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('register_id', 'schema_id')->from(self::TABLE);

		$match = [];
		foreach ($columns as $column) {
			$match[] = $qb->expr()->eq($column, $qb->createNamedParameter($identifier));
		}

		$qb->where($qb->expr()->orX(...$match));
		self::andWhereLive(qb: $qb, includeDeleted: $includeDeleted);
		self::andWhereRegister(qb: $qb, registerIdScope: $registerIdScope);

		$qb->orderBy('register_id')->addOrderBy('schema_id')->setMaxResults(50);

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		$tables = [];
		foreach ($rows as $row) {
			$tables[self::tableOf(row: $row)] = true;
		}

		return array_keys($tables);
	}//end locateIn()

	/**
	 * Leave soft-deleted index rows out, unless they count.
	 *
	 * @param IQueryBuilder $qb             The query.
	 * @param bool          $includeDeleted Whether a soft-deleted row counts.
	 *
	 * @return void
	 */
	private static function andWhereLive(IQueryBuilder $qb, bool $includeDeleted): void {
		if ($includeDeleted === false) {
			$qb->andWhere($qb->expr()->isNull('deleted_at'));
		}
	}//end andWhereLive()

	/**
	 * Keep the query inside one register, when a register scope is given.
	 *
	 * @param IQueryBuilder $qb              The query.
	 * @param int|null      $registerIdScope The register to stay inside, or null for every register.
	 *
	 * @return void
	 */
	private static function andWhereRegister(IQueryBuilder $qb, ?int $registerIdScope): void {
		if ($registerIdScope !== null) {
			$qb->andWhere($qb->expr()->eq('register_id', $qb->createNamedParameter($registerIdScope, IQueryBuilder::PARAM_INT)));
		}
	}//end andWhereRegister()

	/**
	 * Keep the query inside the given schemas, when a schema scope is given.
	 *
	 * @param IQueryBuilder  $qb            The query.
	 * @param list<int>|null $schemaIdScope The schemas to stay inside, or null for every schema.
	 *
	 * @return void
	 */
	private static function andWhereSchemas(IQueryBuilder $qb, ?array $schemaIdScope): void {
		if ($schemaIdScope !== null) {
			$qb->andWhere($qb->expr()->in('schema_id', $qb->createNamedParameter(array_map('intval', $schemaIdScope), IQueryBuilder::PARAM_INT_ARRAY)));
		}
	}//end andWhereSchemas()

	/**
	 * The unprefixed magic table name an index row places its object in.
	 *
	 * @param array<string, mixed> $row The index row.
	 *
	 * @return string
	 */
	private static function tableOf(array $row): string {
		return 'openregister_table_' . (int)$row['register_id'] . '_' . (int)$row['schema_id'];
	}//end tableOf()

	/**
	 * Update the row's index entry, or insert it when there is none.
	 *
	 * @param array{0: int, 1: int} $ids  The register and schema ids.
	 * @param string                $uuid The row's uuid.
	 * @param array<string, mixed>  $row  The row as written.
	 *
	 * @return void
	 */
	private function upsert(array $ids, string $uuid, array $row): void {
		$values = [
			'slug' => self::text(value: $row['_slug'] ?? null),
			'uri' => self::text(value: $row['_uri'] ?? null),
			'deleted_at' => self::deletedAt(deleted: self::isDeleted(value: $row['_deleted'] ?? null)),
		];

		$update = $this->db->getQueryBuilder();
		$update->update(self::TABLE);
		foreach ($values as $column => $value) {
			$update->set($column, $update->createNamedParameter($value));
		}

		$this->whereRows(qb: $update, ids: $ids, uuids: [$uuid]);
		if ((int)$update->executeStatement() > 0) {
			return;
		}

		$insert = $this->db->getQueryBuilder();
		$insert->insert(self::TABLE)
			->setValue('uuid', $insert->createNamedParameter($uuid))
			->setValue('register_id', $insert->createNamedParameter($ids[0], IQueryBuilder::PARAM_INT))
			->setValue('schema_id', $insert->createNamedParameter($ids[1], IQueryBuilder::PARAM_INT));
		foreach ($values as $column => $value) {
			$insert->setValue($column, $insert->createNamedParameter($value));
		}

		$insert->executeStatement();
	}//end upsert()

	/**
	 * Narrow a query to the index rows of the given uuids in one table.
	 *
	 * @param IQueryBuilder         $qb    The query.
	 * @param array{0: int, 1: int} $ids   The register and schema ids.
	 * @param string[]              $uuids The uuids.
	 *
	 * @return void
	 */
	private function whereRows(IQueryBuilder $qb, array $ids, array $uuids): void {
		$qb->where($qb->expr()->in('uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->eq('register_id', $qb->createNamedParameter($ids[0], IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('schema_id', $qb->createNamedParameter($ids[1], IQueryBuilder::PARAM_INT)));
	}//end whereRows()

	/**
	 * Run a maintenance write so that it never fails the object write it follows.
	 *
	 * Inside an open transaction the write runs in a savepoint: on PostgreSQL a
	 * failed statement would otherwise abort the object write's transaction.
	 *
	 * @param string   $what What the write does, for the log.
	 * @param callable $work The write.
	 *
	 * @return void
	 */
	private function guarded(string $what, callable $work): void {
		$savepoint = false;
		try {
			$savepoint = $this->db->inTransaction();
			if ($savepoint === true) {
				$this->db->beginTransaction();
			}

			$work();

			if ($savepoint === true) {
				$this->db->commit();
			}
		} catch (Throwable $e) {
			if ($savepoint === true) {
				$this->rollBackSavepoint();
			}

			$this->logger->error('[ObjectIndex] ' . $what . ' failed: ' . $e->getMessage());
			$this->markIncomplete(reason: $what . ' failed');
		}//end try
	}//end guarded()

	/**
	 * Roll back a maintenance savepoint; a failing rollback is logged, never thrown.
	 *
	 * @return void
	 */
	private function rollBackSavepoint(): void {
		try {
			$this->db->rollBack();
		} catch (Throwable $rollbackError) {
			$this->logger->error('[ObjectIndex] savepoint rollback failed: ' . $rollbackError->getMessage());
		}
	}//end rollBackSavepoint()

	/**
	 * Whether a `_deleted` value marks the row deleted.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return bool
	 */
	private static function isDeleted(mixed $value): bool {
		return in_array($value, self::NOT_DELETED, true) === false;
	}//end isDeleted()

	/**
	 * The deleted_at value to store.
	 *
	 * @param bool $deleted Whether the row is deleted.
	 *
	 * @return string|null
	 */
	private static function deletedAt(bool $deleted): ?string {
		if ($deleted === false) {
			return null;
		}

		return gmdate('Y-m-d H:i:s');
	}//end deletedAt()

	/**
	 * A column value as text, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end text()
}//end class
