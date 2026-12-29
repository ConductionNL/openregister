<?php

/**
 * Keyword search over the text of stored chunks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The keyword search of {@see ChunkMapper}: ranked `ts_rank` on PostgreSQL, an
 * unranked `LIKE` scan elsewhere when the caller asks for it, and `[]` with a
 * warning otherwise. A query that fails is answered with `[]`, never thrown.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ChunkKeywordSearch {

	/**
	 * The chunk table, without the instance prefix.
	 */
	private const TABLE = 'openregister_chunks';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                $db         Database connection.
	 * @param LoggerInterface              $logger     Where an unavailable or failed search is reported.
	 * @param TextSearchConfiguration|null $textSearch The configuration ranked keyword search also stems with
	 *                                                 on PostgreSQL; none keeps the `simple` match alone.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ?TextSearchConfiguration $textSearch = null,
	) {
	}//end __construct()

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
	public function search(KeywordChunkSearch $search): array {
		if ($search->unrankedFallback === true) {
			return $this->searchByKeywordWithFallback(search: $search);
		}

		return $this->searchByKeywordRankedOnly(search: $search);
	}//end search()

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
		$this->logger->warning(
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
		$this->logger->warning(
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
	private static function memberOf(mixed $positionReference): string|null {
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
			->from(self::TABLE)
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
}//end class
