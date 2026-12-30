<?php

/**
 * Vector Query
 *
 * The query embedding, the result limit and the entity filters of one vector search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;

/**
 * One vector similarity query: what to compare against, how many results, and which entities.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final readonly class VectorQuery {
	/**
	 * Bundle the query.
	 *
	 * @param array<int, float>    $embedding The query embedding vector.
	 * @param int                  $limit     The maximum number of results.
	 * @param array<string, mixed> $filters   Entity filters (entity_type, entity_id, max_vectors).
	 */
	public function __construct(
		public array $embedding,
		public int $limit = 10,
		public array $filters = [],
	) {
	}//end __construct()

	/**
	 * The same query widened for the vector half of a hybrid search: the limit times
	 * HybridSearchRequest::CANDIDATE_FACTOR, the widening the keyword half gets too.
	 *
	 * @return self The widened query, with the same embedding and filters.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md#requirement-the-system-must-execute-vector-queries-via-semantic-knncosine-similarity-and-hybrid-reciprocal-rank-fusion-search
	 */
	public function hybridCandidates(): self {
		return new self(
			embedding: $this->embedding,
			limit: $this->limit * HybridSearchRequest::CANDIDATE_FACTOR,
			filters: $this->filters
		);
	}//end hybridCandidates()
}//end class
