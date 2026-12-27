<?php

/**
 * Mapper for chunk entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCP\AppFramework\Db\Entity;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\QueryPage;

/**
 * Class ChunkMapper
 *
 * @method Chunk insert(Entity $entity)
 * @method Chunk update(Entity $entity)
 * @method Chunk insertOrUpdate(Entity $entity)
 * @method Chunk delete(Entity $entity)
 * @method Chunk find(int|string $id)
 * @method Chunk findEntity(IQueryBuilder $query)
 * @method Chunk[] findAll(int|null $limit=null, int|null $offset=null)
 * @method list<Chunk> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Chunk>
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Data-mapper surface: each method is one
 *   query over openregister_chunks (counts, source lookups, work queues, keyword search);
 *   splitting the mapper would scatter the table's query surface without reducing complexity.
 * @SuppressWarnings(PHPMD.TooManyMethods)           Interim: on main before #17398 touched this class; #17019 works it off.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Interim: on main before #17398 touched this class; #17019 works it off.
 */
class ChunkMapper extends QBMapper implements ChunkMapperInterface, ChunkIndexOverviewInterface, ChunkStoreInterface {

	/**
	 * PSR-3 logger; none logs nothing.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                $db         Database connection.
	 * @param LoggerInterface|null         $logger     PSR-3 logger (nullable for BC with existing constructions).
	 * @param TextSearchConfiguration|null $textSearch The configuration ranked keyword search also stems with
	 *                                                 on PostgreSQL; none keeps the `simple` match alone.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	public function __construct(
		IDBConnection $db,
		?LoggerInterface $logger = null,
		private readonly ?TextSearchConfiguration $textSearch = null,
	) {
		parent::__construct(db: $db, tableName: 'openregister_chunks', entityClass: Chunk::class);
		$this->logger = $logger;
	}//end __construct()

	/**
	 * Public wrapper for findEntities (parent protected method).
	 *
	 * @param IQueryBuilder $query The query builder.
	 *
	 * @return list<Chunk> Array of chunks.
	 */
	#[\Override]
	public function findEntitiesPublic(IQueryBuilder $query): array {
		return parent::findEntities(query: $query);
	}//end findEntitiesPublic()

	/**
	 * An object's chunks, keyed by the object's uuid rather than its numeric id.
	 *
	 * @return ObjectChunks The uuid-keyed reader and writer over this table.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	public function objectChunks(): ObjectChunks {
		return new ObjectChunks(chunks: $this, db: $this->db);
	}//end objectChunks()

	/**
	 * Every chunk of one object, in chunk order, by the object's uuid.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return Chunk[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Files\Db\Chunk>
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	#[\Override]
	public function findByObjectUuid(string $objectUuid): array {
		return $this->objectChunks()->find(objectUuid: $objectUuid);
	}//end findByObjectUuid()

	/**
	 * Delete every chunk of one object, by the object's uuid.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	#[\Override]
	public function deleteByObjectUuid(string $objectUuid): void {
		$this->objectChunks()->delete(objectUuid: $objectUuid);
	}//end deleteByObjectUuid()

	/**
	 * Find chunks by source reference.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param int $sourceId Source identifier.
	 *
	 * @phpstan-param non-empty-string $sourceType
	 *
	 * @psalm-param non-empty-string   $sourceType
	 *
	 * @return Chunk[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Files\Db\Chunk>
	 */
	#[\Override]
	public function findBySource(string $sourceType, int $sourceId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($this->isFromSource(qb: $qb, sourceType: $sourceType, sourceId: $sourceId))
			->orderBy('chunk_index', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findBySource()

	/**
	 * Delete chunks by source reference.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param int $sourceId Source identifier.
	 *
	 * @phpstan-param non-empty-string $sourceType
	 * @psalm-param   non-empty-string   $sourceType
	 *
	 * @return void
	 */
	#[\Override]
	public function deleteBySource(string $sourceType, int $sourceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($this->isFromSource(qb: $qb, sourceType: $sourceType, sourceId: $sourceId))
			->executeStatement();
	}//end deleteBySource()

	/**
	 * Get the latest updated timestamp for a source's chunks.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param int $sourceId Source identifier.
	 *
	 * @phpstan-param non-empty-string $sourceType
	 * @psalm-param   non-empty-string   $sourceType
	 *
	 * @return int|null Unix timestamp of the latest update or null when unavailable.
	 */
	#[\Override]
	public function getLatestUpdatedTimestamp(string $sourceType, int $sourceId): ?int {
		$value = $this->maxUpdatedAt(sourceType: $sourceType, sourceId: $sourceId);
		if ($value === false || $value === null) {
			return null;
		}

		$timestamp = strtotime((string)$value);

		if ($timestamp === false) {
			return null;
		}

		return $timestamp;
	}//end getLatestUpdatedTimestamp()

	/**
	 * The raw MAX(updated_at) of a source's chunks.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param int    $sourceId   Source identifier.
	 *
	 * @return mixed The column value, false or null when the source has no chunks.
	 */
	private function maxUpdatedAt(string $sourceType, int $sourceId): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('MAX(updated_at)'), 'max_updated_at')
			->from($this->getTableName())
			->where($this->isFromSource(qb: $qb, sourceType: $sourceType, sourceId: $sourceId));

		$result = $qb->executeQuery();
		$value = $result->fetchOne();
		$result->closeCursor();

		return $value;
	}//end maxUpdatedAt()

	/**
	 * Count all chunks in the database.
	 *
	 * @return int Total chunk count
	 */
	#[\Override]
	public function countAll(): int {
		return $this->countChunks(flag: null);
	}//end countAll()

	/**
	 * Count indexed chunks.
	 *
	 * Chunks are considered indexed if they have been processed by the search engine.
	 *
	 * @return int Indexed chunk count
	 */
	#[\Override]
	public function countIndexed(): int {
		return $this->countChunks(flag: 'indexed');
	}//end countIndexed()

	/**
	 * Count vectorized chunks.
	 *
	 * Chunks that have been converted to vector embeddings.
	 *
	 * @return int Vectorized chunk count
	 */
	#[\Override]
	public function countVectorized(): int {
		return $this->countChunks(flag: 'vectorized');
	}//end countVectorized()

	/**
	 * Count the chunks, or only those with a boolean flag column set.
	 *
	 * @param string|null $flag The flag column (`indexed`, `vectorized`), or null for all chunks.
	 *
	 * @return int The count.
	 */
	private function countChunks(?string $flag): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->getTableName());
		if ($flag !== null) {
			$qb->where($qb->expr()->eq($flag, $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		}

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}//end countChunks()

	/**
	 * Get file source summaries grouped by source_id.
	 *
	 * Aggregates chunks where source_type='file', joining filecache and mimetypes
	 * to return file metadata alongside chunk statistics.
	 *
	 * @param int|null $limit Maximum number of results
	 * @param int|null $offset Offset for pagination
	 * @param string|null $search Optional search filter on file name
	 * @param FileSourceOrder $order The sort field and direction (default: last extracted, descending)
	 *
	 * @return array List of file source summaries
	 */
	#[\Override]
	public function getFileSourceSummaries(
		?int $limit = null,
		?int $offset = null,
		?string $search = null,
		FileSourceOrder $order = new FileSourceOrder(),
	): array {
		$qb = $this->fileSourceSummaryQuery(order: $order, search: $search);
		(new QueryPage(limit: $limit, offset: $offset))->applyTo(qb: $qb);

		return $this->fetchFileSourceSummaries(qb: $qb);
	}//end getFileSourceSummaries()

	/**
	 * The unpaged file-source summary query: file chunks grouped per file, sorted and filtered by name.
	 *
	 * @param FileSourceOrder $order  The sort field and direction.
	 * @param string|null     $search Optional search filter on file name.
	 *
	 * @return IQueryBuilder The query, not yet paged.
	 */
	private function fileSourceSummaryQuery(FileSourceOrder $order, ?string $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$this->selectFileSourceColumns(qb: $qb);
		$qb->from($this->getTableName(), 'ch')
			->innerJoin('ch', 'filecache', 'fc', $qb->expr()->eq('ch.source_id', 'fc.fileid'))
			->leftJoin('fc', 'mimetypes', 'mt', $qb->expr()->eq('fc.mimetype', 'mt.id'))
			->where($qb->expr()->eq('ch.source_type', $qb->createNamedParameter('file', IQueryBuilder::PARAM_STR)))
			->groupBy('ch.source_id', 'fc.name', 'mt.mimetype', 'fc.size')
			->orderBy($order->column(), $order->direction());

		$this->applyFileNameSearch(qb: $qb, search: $search);

		return $qb;
	}//end fileSourceSummaryQuery()

	/**
	 * Select the per-file chunk statistics and file metadata.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return void
	 */
	private function selectFileSourceColumns(IQueryBuilder $qb): void {
		$qb->select('ch.source_id')
			->selectAlias($qb->func()->count('ch.id'), 'chunk_count')
			->selectAlias($qb->createFunction('MIN(ch.created_at)'), 'first_extracted')
			->selectAlias($qb->createFunction('MAX(ch.created_at)'), 'last_extracted')
			->selectAlias('fc.name', 'file_name')
			->selectAlias('mt.mimetype', 'mime_type')
			->selectAlias('fc.size', 'file_size');
	}//end selectFileSourceColumns()

	/**
	 * Run the summary query and shape each row.
	 *
	 * @param IQueryBuilder $qb The paged query.
	 *
	 * @return array List of file source summaries.
	 */
	private function fetchFileSourceSummaries(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = [];

		$row = $result->fetch();
		while ($row !== false) {
			$rows[] = self::fileSourceSummary(row: $row);
			$row = $result->fetch();
		}

		$result->closeCursor();

		return $rows;
	}//end fetchFileSourceSummaries()

	/**
	 * Narrow a file-source query to file names containing the search term.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param string|null   $search The search term; null or empty adds nothing.
	 *
	 * @return void
	 */
	private function applyFileNameSearch(IQueryBuilder $qb, ?string $search): void {
		if ($search === null || $search === '') {
			return;
		}

		$searchPattern = '%' . $this->db->escapeLikeParameter($search) . '%';
		$qb->andWhere(
			$qb->expr()->iLike(
				'fc.name',
				$qb->createNamedParameter($searchPattern, IQueryBuilder::PARAM_STR)
			)
		);
	}//end applyFileNameSearch()

	/**
	 * Shape one aggregated row as a file source summary.
	 *
	 * @param array $row The database row.
	 *
	 * @return array The summary.
	 */
	private static function fileSourceSummary(array $row): array {
		return [
			'sourceId' => (int)$row['source_id'],
			'chunkCount' => (int)$row['chunk_count'],
			'firstExtracted' => $row['first_extracted'],
			'lastExtracted' => $row['last_extracted'],
			'fileName' => $row['file_name'],
			'mimeType' => $row['mime_type'],
			'fileSize' => (int)$row['file_size'],
		];
	}//end fileSourceSummary()

	/**
	 * Count distinct file sources that have chunks.
	 *
	 * @param string|null $search Optional search filter on file name
	 *
	 * @return int Number of distinct file sources
	 */
	#[\Override]
	public function countFileSourceSummaries(?string $search = null): int {
		$qb = $this->db->getQueryBuilder();

		$qb->select($qb->createFunction('COUNT(DISTINCT ch.source_id) as count'))
			->from($this->getTableName(), 'ch')
			->innerJoin('ch', 'filecache', 'fc', $qb->expr()->eq('ch.source_id', 'fc.fileid'))
			->where($qb->expr()->eq('ch.source_type', $qb->createNamedParameter('file', IQueryBuilder::PARAM_STR)));

		$this->applyFileNameSearch(qb: $qb, search: $search);

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countFileSourceSummaries()

	/**
	 * Find unvectorized chunks.
	 *
	 * Retrieves chunks that have been extracted but not yet vectorized, in
	 * FIFO order (`created_at ASC` — this is a work queue, not a relevance
	 * ranking). Consumed by ChunkVectorizationJob.
	 *
	 * @param int|null $limit Maximum number of chunks to return
	 * @param int|null $offset Offset for pagination
	 *
	 * @return Chunk[] Array of unvectorized chunks
	 *
	 * @psalm-return list<\OCA\OpenRegister\Files\Db\Chunk>
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#5.1
	 */
	#[\Override]
	public function findUnvectorized(?int $limit = null, ?int $offset = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($this->isNotVectorized(qb: $qb))
			->orderBy('created_at', 'ASC');

		(new QueryPage(limit: $limit, offset: $offset))->applyTo(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findUnvectorized()

	/**
	 * The condition for a chunk that has no embedding yet.
	 *
	 * @param IQueryBuilder $qb The query builder the condition is for.
	 *
	 * @return string The `vectorized = false` expression.
	 */
	private function isNotVectorized(IQueryBuilder $qb): string {
		return $qb->expr()->eq(
			'vectorized',
			$qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)
		);
	}//end isNotVectorized()

	/**
	 * Ranked keyword search over chunk text (PostgreSQL only).
	 *
	 * Queries `to_tsvector('simple', text_content) @@ plainto_tsquery('simple',
	 * :query)`, ranked by `ts_rank` descending. The expression form matches the
	 * functional GIN index created by Version1Date20260706101000 (a STORED
	 * tsvector generated column is not viable on Nextcloud: Doctrine schema
	 * introspection throws on unknown column types — live-verified amendment,
	 * 2026-07-06). The 'simple' configuration avoids English-only stemming bias
	 * given OpenRegister's Dutch-government usage context (decision 7).
	 *
	 * Each row is shaped for VectorSearchHandler::reciprocalRankFusion()'s
	 * `$keywordResults` input. On non-PostgreSQL platforms, or when the query
	 * fails, returns [] with a logged warning — never throws (no ranked
	 * keyword path existed before this change on any platform, so this is
	 * purely additive).
	 *
	 * @param KeywordChunkSearch $search The query text, the result cap, optional filters (source_type), and
	 *                                   whether non-PostgreSQL platforms run an unranked `LIKE` scan over
	 *                                   `text_content` instead of returning `[]`. That flag defaults to
	 *                                   false so the hybrid-search RRF caller ({@see
	 *                                   \OCA\OpenRegister\Files\Controller\FileSearchController::hybridSearch()})
	 *                                   keeps its documented empty-on-non-Postgres behaviour.
	 *
	 * @return array<int, array{entity_type: string, entity_id: string, score: float,
	 *                          chunk_text: string|null, chunk_index: int, metadata: array, entity_uuid?: string}>
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#3.3
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function searchByKeyword(KeywordChunkSearch $search): array {
		if ($search->unrankedFallback === true) {
			return $this->searchByKeywordWithFallback(search: $search);
		}

		return $this->searchByKeywordRankedOnly(search: $search);
	}//end searchByKeyword()

	/**
	 * Ranked keyword search on PostgreSQL, otherwise the unranked `LIKE` scan.
	 *
	 * @param KeywordChunkSearch $search The query, limit and filters.
	 *
	 * @return array The matching chunks.
	 */
	private function searchByKeywordWithFallback(KeywordChunkSearch $search): array {
		if ($this->isPostgres() === true) {
			return $this->searchByKeywordRanked(search: $search);
		}

		return $this->searchByKeywordUnranked(search: $search);
	}//end searchByKeywordWithFallback()

	/**
	 * Ranked keyword search on PostgreSQL; elsewhere nothing, with a warning.
	 *
	 * @param KeywordChunkSearch $search The query, limit and filters.
	 *
	 * @return array The matching chunks, or `[]` off PostgreSQL.
	 */
	private function searchByKeywordRankedOnly(KeywordChunkSearch $search): array {
		if ($this->isPostgres() === true) {
			return $this->searchByKeywordRanked(search: $search);
		}

		$this->warnRankedSearchUnavailable();
		return [];
	}//end searchByKeywordRankedOnly()

	/**
	 * Log that ranked keyword search needs PostgreSQL.
	 *
	 * @return void
	 */
	private function warnRankedSearchUnavailable(): void {
		$platform = $this->db->getDatabasePlatform();
		$this->logger?->warning(
			message: '[ChunkMapper] Ranked keyword search unavailable: requires PostgreSQL '
				. 'with the tsvector keyword-search index',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'platform' => get_class($platform),
			]
		);
	}//end warnRankedSearchUnavailable()

	/**
	 * Whether the connection is PostgreSQL, where the tsvector index lives.
	 *
	 * @return bool True on PostgreSQL.
	 */
	private function isPostgres(): bool {
		return str_contains(get_class($this->db->getDatabasePlatform()), 'PostgreSQL') === true;
	}//end isPostgres()

	/**
	 * Ranked `ts_rank` keyword search (PostgreSQL); [] with a logged warning when the query fails.
	 *
	 * @param KeywordChunkSearch $search Query text, result cap and filters.
	 *
	 * @return array<int, array{entity_type: string, entity_id: string, score: float,
	 *                          chunk_text: string|null, chunk_index: int, metadata: array, entity_uuid?: string}>
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#3.3
	 */
	private function searchByKeywordRanked(KeywordChunkSearch $search): array {
		[$sql, $params] = $this->rankedStatement(search: $search);
		// A missing GIN index alone does not fail the expression form, it only slows it.
		$rows = $this->fetchedRows(
			execute: fn () => $this->db->executeQuery($sql, $params),
			label: 'Keyword search'
		);
		if ($rows === null) {
			return [];
		}

		return array_map(
			static fn (array $row): array => self::keywordHit(row: $row, score: (float)$row['score']),
			$rows
		);
	}//end searchByKeywordRanked()

	/**
	 * The SQL and parameters of the ranked keyword search: match, rank, source filter and row cap.
	 *
	 * @param KeywordChunkSearch $search Query text, result cap and filters.
	 *
	 * @return array{0: string, 1: array<string, string>} The statement and its parameters.
	 */
	private function rankedStatement(KeywordChunkSearch $search): array {
		[$match, $rank, $params] = $this->rankedMatch(search: $search);
		$where = [$match];

		if ($search->sourceType() !== null) {
			$where[] = 'source_type = :sourceType';
			$params['sourceType'] = $search->sourceType();
		}

		$sql = 'SELECT id, source_type, source_id, source_uuid, text_content, chunk_index, position_reference, '
			. $rank . ' AS score '
			. 'FROM *PREFIX*openregister_chunks '
			. 'WHERE ' . implode(' AND ', $where) . ' '
			. 'ORDER BY score DESC '
			. 'LIMIT ' . $search->rowCap();

		return [$sql, $params];
	}//end rankedStatement()

	/**
	 * The match condition and rank expression of the ranked search, with their parameters.
	 *
	 * @param KeywordChunkSearch $search Query text and term groups.
	 *
	 * @return array{0: string, 1: string, 2: array<string, string>} The match, the rank and the parameters.
	 */
	private function rankedMatch(KeywordChunkSearch $search): array {
		[$simpleQuery, $params] = self::tsQuery(search: $search, configuration: 'simple');
		$tsVector = "to_tsvector('simple', text_content)";
		$match    = $tsVector . ' @@ ' . $simpleQuery;
		$rank     = 'ts_rank(' . $tsVector . ', ' . $simpleQuery . ')';
		$stemmed  = $this->stemmingConfiguration();
		if ($stemmed !== null) {
			// The stemmed arm (search-dutch-language-quality REQ-SDL-001): an
			// inflected form finds its base and the reverse. The configuration
			// is an identifier TextSearchConfiguration vouched for, inlined so
			// the functional GIN index of Version1Date20261121150000 serves it.
			$dutchVector = "to_tsvector('" . $stemmed . "', text_content)";
			$dutchQuery  = self::tsQuery(search: $search, configuration: $stemmed)[0];
			$match       = '(' . $match . ' OR ' . $dutchVector . ' @@ ' . $dutchQuery . ')';
			$rank        = 'GREATEST(' . $rank . ', ts_rank(' . $dutchVector . ', ' . $dutchQuery . '))';
		}

		return [$match, $rank, $params];
	}//end rankedMatch()

	/**
	 * Run a keyword query and fetch its rows; null with a logged warning when it fails, so search degrades.
	 *
	 * @param callable $execute Runs the query and returns its result.
	 * @param string   $label   What the query is, for the warning.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when the query failed.
	 */
	private function fetchedRows(callable $execute, string $label): ?array {
		try {
			$result = $execute();
			$rows   = $result->fetchAll();
			$result->closeCursor();
			return $rows;
		} catch (\Exception $e) {
			$this->warnQueryFailed(label: $label, error: $e);
			return null;
		}
	}//end fetchedRows()

	/**
	 * Log a keyword query that failed and is answered with an empty result.
	 *
	 * @param string     $label What the query is.
	 * @param \Exception $error The failure.
	 *
	 * @return void
	 */
	private function warnQueryFailed(string $label, \Exception $error): void {
		$this->logger?->warning(
			message: '[ChunkMapper] ' . $label . ' query failed; returning empty result',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
			]
		);
	}//end warnQueryFailed()

	/**
	 * The tsquery a keyword search matches, with its parameters.
	 *
	 * The query text as written is one `plainto_tsquery` (every word). A term the
	 * search dictionary expanded (#4038) arrives as groups of alternatives; each
	 * alternative is its own `plainto_tsquery`, OR-ed (`||`) within a group and
	 * AND-ed (`&&`) across groups, so `(fiets OR rijwiel) lamp` finds a chunk with
	 * "rijwiel" and "lamp" and never searches for the word "or".
	 *
	 * @param KeywordChunkSearch $search        The search.
	 * @param string             $configuration The text search configuration, an identifier vouched for.
	 *
	 * @return array{0: string, 1: array<string, string>} The tsquery expression and its parameters.
	 */
	private static function tsQuery(KeywordChunkSearch $search, string $configuration): array {
		if ($search->termGroups === []) {
			return ["plainto_tsquery('" . $configuration . "', :query)", ['query' => $search->query]];
		}

		$params = [];
		$groups = [];
		foreach (array_values($search->termGroups) as $g => $alternatives) {
			$named    = self::namedAlternatives(prefix: 'term' . $g . 'x', alternatives: $alternatives);
			$params   = array_merge($params, $named);
			$groups[] = '(' . self::alternativesClause(configuration: $configuration, names: array_keys($named)) . ')';
		}

		return ['(' . implode(' && ', $groups) . ')', $params];
	}//end tsQuery()

	/**
	 * One term group's alternatives under their parameter names (`<prefix><index>`).
	 *
	 * @param string            $prefix       The group's parameter-name prefix.
	 * @param array<int, mixed> $alternatives The group's alternatives.
	 *
	 * @return array<string, string> The alternatives by parameter name, in order.
	 */
	private static function namedAlternatives(string $prefix, array $alternatives): array {
		$named = [];
		foreach (array_values($alternatives) as $a => $alternative) {
			$named[$prefix . $a] = (string)$alternative;
		}

		return $named;
	}//end namedAlternatives()

	/**
	 * The OR-ed `plainto_tsquery` calls of one term group.
	 *
	 * @param string       $configuration The text search configuration, an identifier vouched for.
	 * @param list<string> $names         The group's parameter names.
	 *
	 * @return string The alternatives joined with `||`.
	 */
	private static function alternativesClause(string $configuration, array $names): string {
		$parts = array_map(
			static fn (string $name): string => "plainto_tsquery('" . $configuration . "', :" . $name . ')',
			$names
		);

		return implode(' || ', $parts);
	}//end alternativesClause()

	/**
	 * The configuration the stemmed arm uses, or null when there is none or it is `simple` already.
	 *
	 * @return string|null The configuration name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function stemmingConfiguration(): ?string {
		$config = $this->textSearch?->active();
		if ($config === null || $config === 'simple') {
			return null;
		}

		return $config;
	}//end stemmingConfiguration()

	/**
	 * Shape one chunk row as a keyword-search hit.
	 *
	 * A chunk of an archive member carries the member's path in `metadata.member`,
	 * so a hit can say which file inside the archive matched; any other chunk has
	 * empty metadata. An object's chunk stamped with the object's uuid carries it
	 * in `entity_uuid`.
	 *
	 * @param array $row   The chunk row.
	 * @param float $score The hit's score.
	 *
	 * @return array{entity_type: string, entity_id: string, score: float,
	 *               chunk_text: string|null, chunk_index: int, metadata: array, entity_uuid?: string}
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private static function keywordHit(array $row, float $score): array {
		$metadata = [];
		$member = self::memberOf(positionReference: ($row['position_reference'] ?? null));
		if ($member !== null) {
			$metadata['member'] = $member;
		}

		return [
			'entity_type' => (string)($row['source_type'] ?? 'file'),
			'entity_id' => (string)$row['source_id'],
			'score' => $score,
			'chunk_text' => $row['text_content'],
			'chunk_index' => (int)$row['chunk_index'],
			'metadata' => $metadata,
		] + self::entityUuid(uuid: ($row['source_uuid'] ?? null));
	}//end keywordHit()

	/**
	 * A hit's `entity_uuid` when the chunk carries its object's uuid: the numeric id may name another table's object.
	 *
	 * @param mixed $uuid The chunk's `source_uuid` column.
	 *
	 * @return array{entity_uuid?: string} The key, or nothing when the chunk names no uuid.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private static function entityUuid(mixed $uuid): array {
		if (is_string($uuid) === true && $uuid !== '') {
			return ['entity_uuid' => $uuid];
		}

		return [];
	}//end entityUuid()

	/**
	 * The archive member path a chunk's stored position reference names, or null.
	 *
	 * @param mixed $positionReference The `position_reference` column: JSON text, an array or null.
	 *
	 * @return string|null The member path, or null for a chunk that is not an archive member's.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private static function memberOf(mixed $positionReference): ?string {
		if (is_string($positionReference) === true) {
			$positionReference = json_decode($positionReference, true);
		}

		$member = null;
		if (is_array($positionReference) === true) {
			$member = ($positionReference['member'] ?? null);
		}

		if (is_string($member) === false || $member === '') {
			return null;
		}

		return $member;
	}//end memberOf()

	/**
	 * Unranked `LIKE` fallback for platforms without a `tsvector` index (e.g. MariaDB).
	 *
	 * Preserves the match set (every chunk whose `text_content` contains the query as a
	 * substring) while degrading ranking — every row scores `0.0` and ordering is by
	 * chunk id rather than relevance. Called only from {@see searchByKeyword()} when
	 * `$unrankedFallback` is true; the pre-existing hybrid-search RRF caller does not
	 * opt in and keeps seeing `[]` on non-PostgreSQL platforms.
	 *
	 * @param KeywordChunkSearch $search Query text, result cap and filters.
	 *
	 * @return array<int, array{entity_type: string, entity_id: string, score: float,
	 *                          chunk_text: string|null, chunk_index: int, metadata: array, entity_uuid?: string}>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function searchByKeywordUnranked(KeywordChunkSearch $search): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('id', 'source_type', 'source_id', 'source_uuid', 'text_content', 'chunk_index', 'position_reference')
			->from($this->getTableName())
			->where($this->containsTerm(qb: $qb, search: $search))
			->orderBy('id', 'ASC')
			->setMaxResults($search->rowCap());

		$this->narrowToSourceType(qb: $qb, search: $search);

		$rows = $this->fetchedRows(execute: fn () => $qb->executeQuery(), label: 'Unranked keyword search');
		if ($rows === null) {
			return [];
		}

		return array_map(static fn (array $row): array => self::keywordHit(row: $row, score: 0.0), $rows);
	}//end searchByKeywordUnranked()

	/**
	 * Restrict a query to the search's source type, when it names one.
	 *
	 * @param IQueryBuilder      $qb     The query to narrow.
	 * @param KeywordChunkSearch $search The search.
	 *
	 * @return void
	 */
	private function narrowToSourceType(IQueryBuilder $qb, KeywordChunkSearch $search): void {
		if ($search->sourceType() === null) {
			return;
		}

		$qb->andWhere(
			$qb->expr()->eq(
				'source_type',
				$qb->createNamedParameter($search->sourceType(), IQueryBuilder::PARAM_STR)
			)
		);
	}//end narrowToSourceType()

	/**
	 * The `LIKE` condition of the unranked scan: the query text as a substring, or,
	 * for a dictionary-expanded term (#4038), one alternative of every group.
	 *
	 * @param IQueryBuilder      $qb     The query the condition is for.
	 * @param KeywordChunkSearch $search The search.
	 *
	 * @return string|ICompositeExpression The condition.
	 */
	private function containsTerm(IQueryBuilder $qb, KeywordChunkSearch $search): string|ICompositeExpression {
		$contains = fn (string $text): string => $qb->expr()->iLike(
			'text_content',
			$qb->createNamedParameter('%' . $this->db->escapeLikeParameter($text) . '%', IQueryBuilder::PARAM_STR)
		);
		if ($search->termGroups === []) {
			return $contains($search->query);
		}

		$groups = [];
		foreach ($search->termGroups as $alternatives) {
			$groups[] = $qb->expr()->orX(...array_map(static fn (mixed $alt): string => $contains((string)$alt), array_values($alternatives)));
		}

		return $qb->expr()->andX(...$groups);
	}//end containsTerm()

	/**
	 * The condition that a chunk belongs to the given source.
	 *
	 * @param IQueryBuilder $qb         The query the condition is for.
	 * @param string        $sourceType Source type identifier.
	 * @param int           $sourceId   Source identifier.
	 *
	 * @return ICompositeExpression
	 */
	private function isFromSource(IQueryBuilder $qb, string $sourceType, int $sourceId): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq('source_type', $qb->createNamedParameter($sourceType, IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT))
		);
	}//end isFromSource()
}//end class
