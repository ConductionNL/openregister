<?php

/**
 * SearchIndexStore: reads and writes `openregister_search_index`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe;
use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Service\Search\TextSearchSql;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The index rows, the candidate query, and the PostgreSQL indexes over the text.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexStore {

	/**
	 * The table, without the instance prefix.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_search_index';

	/**
	 * Rows inserted per statement during a table sync.
	 *
	 * @var int
	 */
	private const INSERT_BATCH = 200;

	/**
	 * Accent folding as object search applies it, resolved once.
	 *
	 * @var SearchFolding|null
	 */
	private ?SearchFolding $folding = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection           $db         The database.
	 * @param TextSearchConfiguration $textSearch The stemming configuration object search uses.
	 * @param LoggerInterface         $logger     Receives failures that never reach the caller.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly TextSearchConfiguration $textSearch,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the index can answer here: PostgreSQL only.
	 *
	 * @return bool
	 */
	public function supported(): bool {
		return $this->db->getDatabasePlatform() instanceof PostgreSQLPlatform;
	}//end supported()

	/**
	 * Write the row of one object, replacing the one it had.
	 *
	 * @param string $uuid       The object uuid.
	 * @param int    $registerId The register id.
	 * @param int    $schemaId   The schema id.
	 * @param string $text       The searchable text (SearchIndexText).
	 *
	 * @return void
	 */
	public function upsert(string $uuid, int $registerId, int $schemaId, string $text): void {
		$now = new DateTimeImmutable();
		$update = $this->db->getQueryBuilder();
		$update->update(self::TABLE)
			->set('register_id', $update->createNamedParameter($registerId, IQueryBuilder::PARAM_INT))
			->set('schema_id', $update->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT))
			->set('search_text', $update->createNamedParameter($text))
			->set('indexed_at', $update->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($update->expr()->eq('object_uuid', $update->createNamedParameter($uuid)));
		if ($update->executeStatement() > 0) {
			return;
		}

		$this->insertRows(rows: [['uuid' => $uuid, 'register' => $registerId, 'schema' => $schemaId, 'text' => $text]], now: $now);
	}//end upsert()

	/**
	 * Remove the row of one object.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return void
	 */
	public function remove(string $uuid): void {
		$delete = $this->db->getQueryBuilder();
		$delete->delete(self::TABLE)->where($delete->expr()->eq('object_uuid', $delete->createNamedParameter($uuid)));
		$delete->executeStatement();
	}//end remove()

	/**
	 * Remove every row of one object table.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return void
	 */
	public function removeTable(int $registerId, int $schemaId): void {
		$delete = $this->db->getQueryBuilder();
		$delete->delete(self::TABLE)
			->where($delete->expr()->eq('register_id', $delete->createNamedParameter($registerId, IQueryBuilder::PARAM_INT)))
			->andWhere($delete->expr()->eq('schema_id', $delete->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)));
		$delete->executeStatement();
	}//end removeTable()

	/**
	 * Insert rows for objects the index does not hold yet; an object it already holds is rewritten.
	 *
	 * @param array<int, array{uuid: string, register: int, schema: int, text: string}> $rows The rows.
	 * @param DateTimeImmutable|null                                                    $now  The index time; now when null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function insertRows(array $rows, ?DateTimeImmutable $now=null): void {
		$indexedAt = ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');
		foreach (array_chunk($rows, self::INSERT_BATCH) as $batch) {
			$this->insertBatch(batch: $batch, indexedAt: $indexedAt);
		}
	}//end insertRows()

	/**
	 * Insert or rewrite one batch of rows in a single statement.
	 *
	 * @param array<int, array{uuid: string, register: int, schema: int, text: string}> $batch     The rows.
	 * @param string                                                                    $indexedAt The index time, as stored.
	 *
	 * @return void
	 */
	private function insertBatch(array $batch, string $indexedAt): void {
		$values = [];
		$params = [];
		foreach ($batch as $row) {
			$values[] = '(?, ?, ?, ?, ?)';
			array_push($params, $row['uuid'], $row['register'], $row['schema'], $row['text'], $indexedAt);
		}

		$this->db->executeStatement(
			'INSERT INTO *PREFIX*' . self::TABLE . ' (object_uuid, register_id, schema_id, search_text, indexed_at) VALUES '
			. implode(', ', $values)
			. ' ON CONFLICT (object_uuid) DO UPDATE SET register_id = EXCLUDED.register_id, schema_id = EXCLUDED.schema_id,'
			. ' search_text = EXCLUDED.search_text, indexed_at = EXCLUDED.indexed_at',
			$params
		);
	}//end insertBatch()

	/**
	 * How many rows one object table has in the index.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return int
	 */
	public function countTable(int $registerId, int $schemaId): int {
		$select = $this->db->getQueryBuilder();
		$select->select($select->func()->count('*', 'n'))
			->from(self::TABLE)
			->where($select->expr()->eq('register_id', $select->createNamedParameter($registerId, IQueryBuilder::PARAM_INT)))
			->andWhere($select->expr()->eq('schema_id', $select->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)));
		$result = $select->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countTable()

	/**
	 * The schemas among the given ones whose indexed text can match the term.
	 *
	 * The match is wider than object search's own: the accent-folded substring
	 * over all of an object's text, or its stemmed words. So every schema that
	 * object search would find the term in is returned; a schema returned here
	 * may still turn out to have no hit.
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids.
	 * @param string          $term      The operator-free search term.
	 *
	 * @return array<int, int> The schema ids that may hold a hit.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function candidateSchemas(array $schemaIds, string $term): array {
		if ($schemaIds === []) {
			return [];
		}

		$params = array_map('intval', $schemaIds);
		$sql    = self::schemaFilterPrefix(count: count($params))
			. $this->folding()->match(quotedColumn: 'search_text', quotedPattern: '?', nullSafe: false);
		$params[] = '%' . $term . '%';

		$stemmed = $this->stemmedTermClause();
		if ($stemmed !== null) {
			$sql     .= ' OR ' . $stemmed;
			$params[] = $term;
		}

		return $this->fetchSchemaIds(sql: $sql . ')', params: $params);
	}//end candidateSchemas()

	/**
	 * The start of the query that selects the schema ids, among `count` bound ones, whose text matches.
	 *
	 * @param int $count How many schema ids are bound.
	 *
	 * @return string The query up to and including the opening parenthesis of the match.
	 */
	private static function schemaFilterPrefix(int $count): string {
		return 'SELECT DISTINCT schema_id FROM *PREFIX*' . self::TABLE
			. ' WHERE schema_id IN (' . implode(', ', array_fill(0, $count, '?')) . ') AND (';
	}//end schemaFilterPrefix()

	/**
	 * The clause that matches the stemmed words of the text against one bound term.
	 *
	 * @return string|null The clause with one `?` for the term; null when the database does not stem.
	 */
	private function stemmedTermClause(): ?string {
		$stemming = $this->stemming();
		if ($stemming === null) {
			return null;
		}

		return TextSearchSql::vector(config: $stemming, column: 'search_text')
			. ' @@ ' . TextSearchSql::query(config: $stemming, quotedTerm: '?');
	}//end stemmedTermClause()

	/**
	 * Run a query whose one column is a schema id, and return those ids.
	 *
	 * @param string            $sql    The query.
	 * @param array<int, mixed> $params Its bound values.
	 *
	 * @return array<int, int> The schema ids.
	 */
	private function fetchSchemaIds(string $sql, array $params): array {
		$result = $this->db->executeQuery($sql, $params);
		$ids    = array_map('intval', $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();

		return $ids;
	}//end fetchSchemaIds()

	/**
	 * Create the trigram and full-text indexes over the text, where the database offers them.
	 *
	 * @return void
	 */
	public function ensureIndexes(): void {
		if ($this->supported() === false) {
			return;
		}

		// Nextcloud replaces *PREFIX* in the index name as well as in the table name.
		$table = '*PREFIX*' . self::TABLE;
		if ((new MagicPgTrgmProbe(db: $this->db, logger: $this->logger))->available() === true) {
			$folded = $this->folding()->column(quotedColumn: 'search_text', nullSafe: false);
			$this->createIndex(sql: "CREATE INDEX IF NOT EXISTS {$table}_trgm_idx ON {$table} USING GIN (({$folded}) gin_trgm_ops)");
		}

		$stemming = $this->stemming();
		if ($stemming !== null) {
			$vector = TextSearchSql::vector(config: $stemming, column: 'search_text');
			$this->createIndex(sql: "CREATE INDEX IF NOT EXISTS {$table}_fts_{$stemming}_idx ON {$table} USING GIN (({$vector}))");
		}
	}//end ensureIndexes()

	/**
	 * Run one CREATE INDEX; a failure is logged, the index then reads unindexed.
	 *
	 * @param string $sql The statement.
	 *
	 * @return void
	 */
	private function createIndex(string $sql): void {
		try {
			$this->db->executeStatement($sql);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[SearchIndex] Could not create an index over the search text: {error}',
				context: ['error' => $e->getMessage()]
			);
		}
	}//end createIndex()

	/**
	 * Accent folding when the database offers it, else the case-insensitive match.
	 *
	 * @return SearchFolding
	 */
	private function folding(): SearchFolding {
		$this->folding ??= (new MagicUnaccentProbe(db: $this->db, logger: $this->logger))->folding(wanted: true);

		return $this->folding;
	}//end folding()

	/**
	 * The stemming configuration object search uses, or null when it does not stem.
	 *
	 * @return string|null
	 */
	private function stemming(): ?string {
		$config = $this->textSearch->active();
		if ($config === null || $config === 'simple') {
			return null;
		}

		return $config;
	}//end stemming()
}//end class
