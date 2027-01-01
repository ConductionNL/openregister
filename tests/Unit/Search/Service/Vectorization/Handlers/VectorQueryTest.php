<?php

/**
 * VectorQuery::hybridCandidates(): the widened query for the vector half of a hybrid search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery::class)]
class VectorQueryTest extends TestCase {

	public function testHybridCandidatesMultipliesTheLimitByTheCandidateFactor(): void {
		$query = new VectorQuery(embedding: [0.1, 0.2], limit: 7, filters: ['entity_type' => 'file']);

		$widened = $query->hybridCandidates();

		$this->assertSame(7 * HybridSearchRequest::CANDIDATE_FACTOR, $widened->limit);
		$this->assertSame(14, $widened->limit);
	}//end testHybridCandidatesMultipliesTheLimitByTheCandidateFactor()

	public function testHybridCandidatesKeepsTheEmbeddingAndFilters(): void {
		$filters = ['entity_type' => 'object', 'entity_id' => ['a', 'b'], 'max_vectors' => 50];
		$query   = new VectorQuery(embedding: [0.5, -0.25, 1.0], limit: 3, filters: $filters);

		$widened = $query->hybridCandidates();

		$this->assertSame([0.5, -0.25, 1.0], $widened->embedding);
		$this->assertSame($filters, $widened->filters);
	}//end testHybridCandidatesKeepsTheEmbeddingAndFilters()

	public function testHybridCandidatesLeavesTheOriginalQueryUnchanged(): void {
		$query = new VectorQuery(embedding: [1.0], limit: 5);

		$widened = $query->hybridCandidates();

		$this->assertNotSame($query, $widened);
		$this->assertSame(5, $query->limit);
	}//end testHybridCandidatesLeavesTheOriginalQueryUnchanged()
}//end class
