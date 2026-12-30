<?php

/**
 * ChunkMapperInterface: the public surface of ChunkMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Every public method of ChunkMapper. Callers depend on this interface, not on the class.
 */
interface ChunkMapperInterface {

	/**
	 * Public wrapper for findEntities (parent protected method).
	 *
	 * @param IQueryBuilder $query The query builder.
	 *
	 * @return list<\OCA\OpenRegister\Files\Db\Chunk> Array of chunks.
	 */
	public function findEntitiesPublic(IQueryBuilder $query): array;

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
	 * @return list<\OCA\OpenRegister\Files\Db\Chunk>
	 *
	 * @psalm-return list<\OCA\OpenRegister\Files\Db\Chunk>
	 */
	public function findBySource(string $sourceType, int $sourceId): array;

	/**
	 * Delete every chunk of one source.
	 *
	 * @param string $sourceType The source type (e.g. 'object', 'file').
	 * @param int    $sourceId   The source id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
	 */
	public function deleteBySource(string $sourceType, int $sourceId): void;

	/**
	 * Every chunk of one object, in chunk order, by the object's uuid.
	 *
	 * An object's numeric id repeats across register/schema tables, so its chunks are found by its uuid.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return list<\OCA\OpenRegister\Files\Db\Chunk>
	 *
	 * @psalm-return list<\OCA\OpenRegister\Files\Db\Chunk>
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	public function findByObjectUuid(string $objectUuid): array;

	/**
	 * Delete every chunk of one object, by the object's uuid.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	public function deleteByObjectUuid(string $objectUuid): void;

	/**
	 * Count all chunks in the database.
	 *
	 * @return int Total chunk count
	 */
	public function countAll(): int;

	/**
	 * Count vectorized chunks.
	 *
	 * Chunks that have been converted to vector embeddings.
	 *
	 * @return int Vectorized chunk count
	 */
	public function countVectorized(): int;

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
	public function searchByKeyword(KeywordChunkSearch $search): array;
}//end interface
