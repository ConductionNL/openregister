<?php

/**
 * HybridSearchRequest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Vectorization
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

namespace OCA\OpenRegister\Search\Service\Vectorization;

/**
 * One hybrid search: the query text, the keyword hits to fuse with the vector hits, and how.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class HybridSearchRequest {
	/**
	 * How many candidates each half of a hybrid search fetches per wanted result.
	 *
	 * The vector half is fetched at limit times this factor; callers fetch the
	 * keyword half they hand in with the same factor, so neither half dominates
	 * the fused ranking just by contributing more candidates (openregister#14264).
	 *
	 * @var integer
	 */
	public const CANDIDATE_FACTOR = 2;

	/**
	 * Describe a hybrid search.
	 *
	 * @param string               $query          The query text; its embedding comes from the configured provider.
	 * @param array                $keywordResults The keyword search hits to fuse.
	 * @param int                  $limit          Maximum results.
	 * @param array<string, float> $weights        Weight per source: `keyword` and `vector`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function __construct(
		public readonly string $query,
		public readonly array $keywordResults = [],
		public readonly int $limit = 20,
		public readonly array $weights = ['keyword' => 0.5, 'vector' => 0.5],
	) {
	}//end __construct()

	/**
	 * Filters on the vector side (entity_type, entity_id), as on a semantic search.
	 *
	 * @var array<string, mixed>
	 */
	private array $filters = [];

	/**
	 * This search with filters on its vector side.
	 *
	 * @param array<string, mixed> $filters The filters (entity_type, entity_id); empty for none.
	 *
	 * @return self A copy carrying the filters.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function withFilters(array $filters): self {
		$copy = clone $this;
		$copy->filters = $filters;

		return $copy;
	}//end withFilters()

	/**
	 * The filters on the vector side; empty for none.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function filters(): array {
		return $this->filters;
	}//end filters()
}//end class
