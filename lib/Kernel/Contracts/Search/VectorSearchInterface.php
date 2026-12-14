<?php

/**
 * VectorSearchInterface: semantic and hybrid search over the stored vectors.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCA\OpenRegister\Search\Service\Vectorization\SemanticSearchRequest;

/**
 * Search the stored vectors by meaning, alone or fused with keyword search.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
interface VectorSearchInterface {

	/**
	 * The nearest stored vectors to a query text.
	 *
	 * @param SemanticSearchRequest $request The query, limit and filters.
	 *
	 * @return array<int, array<string, mixed>> The hits, best first.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function semanticSearch(SemanticSearchRequest $request): array;

	/**
	 * Semantic and keyword hits fused into one ranking.
	 *
	 * @param HybridSearchRequest $request The query, limit, filters and weights.
	 *
	 * @return array The fused results and their timing.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function hybridSearch(HybridSearchRequest $request): array;
}//end interface
