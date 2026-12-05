<?php

/**
 * MagicObjectIndex: where each object lives, one row per object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use DateTime;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Read and write `openregister_object_index`: uuid, slug, uri, register, schema and
 * deletion time of every object in the per register+schema tables.
 *
 * It answers one question: which table holds this uuid. A lookup by uuid with no
 * register or schema reads it once instead of a UNION ALL over every magic table.
 *
 * The index is a locator, not a filter. A reader still fetches the row from the
 * table it names and applies the soft-delete rule there, so a stale `deleted_at`
 * or a row left behind by a hard delete can never make a reader return something
 * the table does not hold. A missing index row can hide an object, which is why
 * the reader trusts absence only after the backfill completed (BACKFILL_FLAG).
 *
 * Every method is a no-op (or answers null) when the table does not exist yet,
 * i.e. before the migration ran, or on a platform without a portable upsert.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
final class MagicObjectIndex {

	/**
	 * The index table, without prefix.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_object_index';

	/**
	 * The app config key the repair step sets once every existing row is indexed.
	 *
	 * @var string
	 */
	public const BACKFILL_FLAG = 'object_index_backfilled';

	/**
	 * The bare name stem of a magic table.
	 *
	 * @var string
	 */
	private const MAGIC_STEM = 'openregister_table_';

	/**
	 * The most rows in one multi-row upsert, and the most values in one IN list.
	 *
	 * @var integer
	 */
	private const CHUNK = 500;

	/**
	 * The longest slug the index stores.
	 *
	 * @var integer
	 */
	private const SLUG_LENGTH = 255;

	/**
	 * Whether the table exists, once asked.
	 *
	 * @var boolean|null
	 */
	private ?bool $available = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db          The connection.
	 * @param Closure|string  $tablePrefix The configured table prefix (`dbtableprefix`), or a closure answering it on first need.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private Closure|string $tablePrefix,
	) {
	}//end __construct()

	/**
	 * The table prefix, resolved once.
	 *
	 * @return string
	 */
	private function prefix(): string {
		if ($this->tablePrefix instanceof Closure) {
			$this->tablePrefix = (string)($this->tablePrefix)();
		}

		return $this->tablePrefix;
	}//end prefix()

	/**
	 * Whether the index can be read and written here.
	 *
	 * False before the migration created the table, and on a platform this
	 * class has no upsert for. A positive answer is kept for this instance.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function available(): bool {
		if ($this->available === true) {
			return true;
		}

		$platform = $this->platform();
		if ($platform === null) {
			return false;
		}

		$sql = 'SELECT 1 FROM information_schema.tables WHERE table_name = ? AND table_schema = DATABASE()';
		if ($platform === IDBConnection::PLATFORM_POSTGRES) {
			$sql = 'SELECT 1 FROM information_schema.tables WHERE table_name = ? AND table_schema = current_schema()';
		}

		if ($platform === IDBConnection::PLATFORM_SQLITE) {
			$sql = "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?";
		}

		try {
			$result = $this->db->executeQuery($sql, [$this->prefix() . self::TABLE]);
			$found  = $result->fetchOne();
			$result->closeCursor();
		} catch (\Throwable) {
			return false;
		}

		if ($found !== false && $found !== null) {
			$this->available = true;
		}

		return $this->available === true;
	}//end available()

	/**
	 * Record rows of one magic table: insert each, or update its slug, uri and deletion time.
	 *
	 * One statement per CHUNK rows. A failure throws, so a write in a transaction rolls back
	 * with its index row instead of leaving the two apart.
	 *
	 * @param int                                $registerId The register of the table.
	 * @param int                                $schemaId   The schema of the table.
	 * @param array<int, array<string, mixed>>   $rows       Magic table rows: `_uuid`, and `_slug`, `_uri`, `_deleted` when present.
	 *
	 * @return int The number of rows sent.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function record(int $registerId, int $schemaId, array $rows): int {
		if ($this->available() === false) {
			return 0;
		}

		$entries = [];
		foreach ($rows as $row) {
			$entry = self::entryOf(row: $row);
			if ($entry !== null) {
				$entries[$entry['uuid']] = $entry;
			}
		}

		foreach (array_chunk(array_values($entries), self::CHUNK) as $chunk) {
			$this->upsert(registerId: $registerId, schemaId: $schemaId, entries: $chunk);
		}

		return count($entries);
	}//end record()

	/**
	 * Stamp the deletion time on live index rows of one table.
	 *
	 * @param int                     $registerId The register of the table.
	 * @param int                     $schemaId   The schema of the table.
	 * @param array<int, string>|null $uuids      The uuids soft-deleted, or null for every row of the table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function markDeleted(int $registerId, int $schemaId, ?array $uuids): void {
		if ($this->available() === false) {
			return;
		}

		foreach ($this->uuidChunks(uuids: $uuids) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->update(self::TABLE)
				->set('deleted_at', $qb->createNamedParameter((new DateTime())->format('Y-m-d H:i:s')));
			$this->whereTable(qb: $qb, registerId: $registerId, schemaId: $schemaId, uuids: $chunk);
			$qb->andWhere($qb->expr()->isNull('deleted_at'));
			$qb->executeStatement();
		}
	}//end markDeleted()

	/**
	 * Remove index rows of one table.
	 *
	 * Only the rows naming this table: an object since written to another table
	 * keeps the index row that points there.
	 *
	 * @param int                     $registerId The register of the table.
	 * @param int                     $schemaId   The schema of the table.
	 * @param array<int, string>|null $uuids      The uuids removed, or null for every row of the table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function forget(int $registerId, int $schemaId, ?array $uuids): void {
		if ($this->available() === false) {
			return;
		}

		foreach ($this->uuidChunks(uuids: $uuids) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete(self::TABLE);
			$this->whereTable(qb: $qb, registerId: $registerId, schemaId: $schemaId, uuids: $chunk);
			$qb->executeStatement();
		}
	}//end forget()

	/**
	 * Which tables hold these uuids.
	 *
	 * Deleted and live rows alike: the caller's table read applies the soft-delete rule.
	 *
	 * @param array<int, string> $uuids           The uuids to find.
	 * @param int|null           $registerIdScope Only rows of this register (null: any).
	 * @param list<int>|null     $schemaIdScope   Only rows of these schemas (null: any).
	 *
	 * @return list<array{uuid: string, registerId: int, schemaId: int}>|null The hits, or null when the index cannot be read.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function locate(array $uuids, ?int $registerIdScope=null, ?array $schemaIdScope=null): ?array {
		if ($this->available() === false) {
			return null;
		}

		if ($schemaIdScope === []) {
			return [];
		}

		$hits = [];
		foreach (array_chunk(array_values(array_unique(array_map('strval', $uuids))), self::CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('uuid', 'register_id', 'schema_id')
				->from(self::TABLE)
				->where($qb->expr()->in('uuid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			if ($registerIdScope !== null) {
				$qb->andWhere($qb->expr()->eq('register_id', $qb->createNamedParameter($registerIdScope, IQueryBuilder::PARAM_INT)));
			}

			if ($schemaIdScope !== null) {
				$qb->andWhere($qb->expr()->in('schema_id', $qb->createNamedParameter($schemaIdScope, IQueryBuilder::PARAM_INT_ARRAY)));
			}

			$result = $qb->executeQuery();
			foreach ($result->fetchAll() as $row) {
				$hits[] = [
					'uuid' => (string)$row['uuid'],
					'registerId' => (int)$row['register_id'],
					'schemaId' => (int)$row['schema_id'],
				];
			}

			$result->closeCursor();
		}//end foreach

		return $hits;
	}//end locate()

	/**
	 * Index every row of one magic table, batch by batch in `_id` order.
	 *
	 * Idempotent: each batch is an upsert, so running it again changes nothing
	 * but slugs, uris and deletion times that moved meanwhile.
	 *
	 * @param int $registerId The register of the table.
	 * @param int $schemaId   The schema of the table.
	 * @param int $batchSize  The rows read and written per batch.
	 *
	 * @return int The number of rows indexed.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function reindexTable(int $registerId, int $schemaId, int $batchSize=self::CHUNK): int {
		if ($this->available() === false) {
			return 0;
		}

		$table   = self::MAGIC_STEM . $registerId . '_' . $schemaId;
		$afterId = 0;
		$indexed = 0;
		do {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($table)
				->where($qb->expr()->gt('_id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
				->orderBy('_id', 'ASC')
				->setMaxResults(max(1, $batchSize));
			$result = $qb->executeQuery();
			$rows   = $result->fetchAll();
			$result->closeCursor();

			if ($rows === []) {
				break;
			}

			$indexed += $this->record(registerId: $registerId, schemaId: $schemaId, rows: $rows);
			$afterId  = (int)end($rows)['_id'];
		} while (count($rows) >= $batchSize);

		return $indexed;
	}//end reindexTable()

	/**
	 * Every magic table of this instance, as register and schema ids.
	 *
	 * @return list<array{registerId: int, schemaId: int}>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function magicTables(): array {
		$platform = $this->platform();
		$sql      = 'SELECT table_name FROM information_schema.tables WHERE table_name LIKE ? AND table_schema = DATABASE()';
		if ($platform === IDBConnection::PLATFORM_POSTGRES) {
			$sql = 'SELECT table_name FROM information_schema.tables WHERE table_name LIKE ? AND table_schema = current_schema()';
		}

		if ($platform === IDBConnection::PLATFORM_SQLITE) {
			$sql = "SELECT name AS table_name FROM sqlite_master WHERE type = 'table' AND name LIKE ?";
		}

		$result = $this->db->executeQuery($sql, [$this->prefix() . self::MAGIC_STEM . '%']);
		$rows   = $result->fetchAll();
		$result->closeCursor();

		$tables  = [];
		$pattern = '/^' . preg_quote($this->prefix() . self::MAGIC_STEM, '/') . '(\d+)_(\d+)$/';
		foreach ($rows as $row) {
			$name = (string)($row['table_name'] ?? $row['TABLE_NAME'] ?? '');
			if (preg_match($pattern, $name, $matches) === 1) {
				$tables[] = ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2]];
			}
		}

		return $tables;
	}//end magicTables()

	/**
	 * The index entry of one magic table row, or null for a row without a uuid.
	 *
	 * @param array<string, mixed> $row The row: `_uuid`, and `_slug`, `_uri`, `_deleted` when present.
	 *
	 * @return array{uuid: string, slug: string|null, uri: string|null, deletedAt: string|null}|null
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public static function entryOf(array $row): ?array {
		$uuid = $row['_uuid'] ?? null;
		if (is_scalar($uuid) === false || (string)$uuid === '') {
			return null;
		}

		$slug = self::text(value: ($row['_slug'] ?? null));
		if ($slug !== null) {
			$slug = mb_substr($slug, 0, self::SLUG_LENGTH);
		}

		return [
			'uuid' => (string)$uuid,
			'slug' => $slug,
			'uri' => self::text(value: ($row['_uri'] ?? null)),
			'deletedAt' => self::deletedAt(marker: ($row['_deleted'] ?? null)),
		];
	}//end entryOf()

	/**
	 * A scalar column value as a non-empty string, or null.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end text()

	/**
	 * The deletion time a `_deleted` marker carries: its `time`, or now when it has none.
	 *
	 * @param mixed $marker The marker: null, a JSON string or an array.
	 *
	 * @return string|null The time as `Y-m-d H:i:s`, or null for a live row.
	 */
	private static function deletedAt(mixed $marker): ?string {
		if (is_string($marker) === true) {
			$trimmed = trim($marker);
			if ($trimmed === '' || strtolower($trimmed) === 'null') {
				return null;
			}

			$decoded = json_decode($trimmed, true);
			$marker  = ['time' => null];
			if (is_array($decoded) === true) {
				$marker = $decoded;
			}
		}

		if (is_array($marker) === false || $marker === []) {
			return null;
		}

		$time = $marker['time'] ?? null;
		if (is_string($time) === true && strtotime($time) !== false) {
			return date('Y-m-d H:i:s', (int)strtotime($time));
		}

		return (new DateTime())->format('Y-m-d H:i:s');
	}//end deletedAt()

	/**
	 * Run one multi-row upsert.
	 *
	 * @param int                                                                                 $registerId The register.
	 * @param int                                                                                 $schemaId   The schema.
	 * @param list<array{uuid: string, slug: string|null, uri: string|null, deletedAt: string|null}> $entries    The entries.
	 *
	 * @return void
	 */
	private function upsert(int $registerId, int $schemaId, array $entries): void {
		$values = [];
		$params = [];
		foreach ($entries as $entry) {
			$values[] = '(?, ?, ?, ?, ?, ?)';
			array_push($params, $entry['uuid'], $entry['slug'], $entry['uri'], $registerId, $schemaId, $entry['deletedAt']);
		}

		$sql = 'INSERT INTO *PREFIX*' . self::TABLE . ' (uuid, slug, uri, register_id, schema_id, deleted_at) VALUES '
			. implode(', ', $values);
		if ($this->platform() === IDBConnection::PLATFORM_MYSQL) {
			$sql .= ' ON DUPLICATE KEY UPDATE slug = VALUES(slug), uri = VALUES(uri), deleted_at = VALUES(deleted_at)';
		} else {
			$sql .= ' ON CONFLICT (uuid, register_id, schema_id) DO UPDATE SET'
				. ' slug = excluded.slug, uri = excluded.uri, deleted_at = excluded.deleted_at';
		}

		$this->db->executeStatement($sql, $params);
	}//end upsert()

	/**
	 * Restrict a query to the index rows of one table, and to some uuids when given.
	 *
	 * @param IQueryBuilder           $qb         The query.
	 * @param int                     $registerId The register.
	 * @param int                     $schemaId   The schema.
	 * @param array<int, string>|null $uuids      The uuids, or null for all.
	 *
	 * @return void
	 */
	private function whereTable(IQueryBuilder $qb, int $registerId, int $schemaId, ?array $uuids): void {
		$qb->where($qb->expr()->eq('register_id', $qb->createNamedParameter($registerId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('schema_id', $qb->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)));
		if ($uuids !== null) {
			$qb->andWhere($qb->expr()->in('uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));
		}
	}//end whereTable()

	/**
	 * The uuids in IN-list sized chunks; one null chunk for "every row".
	 *
	 * @param array<int, string>|null $uuids The uuids, or null.
	 *
	 * @return array<int, array<int, string>|null>
	 */
	private function uuidChunks(?array $uuids): array {
		if ($uuids === null) {
			return [null];
		}

		$uuids = array_values(array_unique(array_filter(array_map('strval', $uuids), static fn (string $uuid): bool => $uuid !== '')));

		return array_chunk($uuids, self::CHUNK);
	}//end uuidChunks()

	/**
	 * The platform when it has an upsert this class writes, else null.
	 *
	 * @return string|null One of the PLATFORM_MYSQL, PLATFORM_POSTGRES, PLATFORM_SQLITE constants, or null.
	 */
	private function platform(): ?string {
		try {
			$platform = $this->db->getDatabaseProvider();
		} catch (\Throwable) {
			return null;
		}

		$supported = [IDBConnection::PLATFORM_MYSQL, IDBConnection::PLATFORM_POSTGRES, IDBConnection::PLATFORM_SQLITE];
		if (in_array($platform, $supported, true) === true) {
			return $platform;
		}

		return null;
	}//end platform()
}//end class
