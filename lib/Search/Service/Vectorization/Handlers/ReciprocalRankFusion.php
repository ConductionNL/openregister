<?php

/**
 * Reciprocal Rank Fusion
 *
 * Fuses a vector and a keyword result list into one ranking.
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

/**
 * Reciprocal Rank Fusion (RRF) of a vector and a keyword result list, and where each fused result came from.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class ReciprocalRankFusion {

	/**
	 * The Reciprocal Rank Fusion constant k.
	 *
	 * @var integer
	 */
	private const RRF_K = 60;

	/**
	 * The scoring fields of a fused result before either side ranks it.
	 *
	 * @var array<string, mixed>
	 */
	private const UNRANKED = [
		'combined_score' => 0,
		'in_vector' => false,
		'in_keyword' => false,
		'vector_rank' => null,
		'keyword_rank' => null,
	];

	/**
	 * How many fused results came from the vector side, the keyword side, or both.
	 *
	 * @param array<int, array<string, mixed>> $results The fused results.
	 *
	 * @return array{vector_only: int, keyword_only: int, both: int}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md#requirement-the-system-must-execute-vector-queries-via-semantic-knncosine-similarity-and-hybrid-reciprocal-rank-fusion-search
	 */
	public function sourceBreakdown(array $results): array {
		$breakdown = ['vector_only' => 0, 'keyword_only' => 0, 'both' => 0];
		foreach ($results as $result) {
			$source = self::fusedSource(result: $result);
			if ($source !== null) {
				$breakdown[$source]++;
			}
		}

		return $breakdown;
	}//end sourceBreakdown()

	/**
	 * Which side(s) one fused result came from.
	 *
	 * @param array<string, mixed> $result The fused result.
	 *
	 * @return string|null `both`, `vector_only`, `keyword_only`, or null for neither.
	 */
	private static function fusedSource(array $result): ?string {
		if ($result['in_vector'] === true) {
			if ($result['in_keyword'] === true) {
				return 'both';
			}

			return 'vector_only';
		}

		if ($result['in_keyword'] === true) {
			return 'keyword_only';
		}

		return null;
	}//end fusedSource()

	/**
	 * Fuse two plain result lists, each with its weight.
	 *
	 * @param array<int, array<string, mixed>> $vector        The vector results, best first.
	 * @param float                            $vectorWeight  The vector side's weight.
	 * @param array<int, array<string, mixed>> $keyword       The keyword results, best first.
	 * @param float                            $keywordWeight The keyword side's weight.
	 *
	 * @return array<int, array<string, mixed>> Every fused result, best first.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md#requirement-the-system-must-execute-vector-queries-via-semantic-knncosine-similarity-and-hybrid-reciprocal-rank-fusion-search
	 */
	public function fuseWeighted(array $vector, float $vectorWeight, array $keyword, float $keywordWeight): array {
		return $this->fuse(
			vector: new RankedResults(results: $vector, weight: $vectorWeight),
			keyword: new RankedResults(results: $keyword, weight: $keywordWeight)
		);
	}//end fuseWeighted()

	/**
	 * Combine search results using Reciprocal Rank Fusion (RRF)
	 *
	 * @param RankedResults $vector  Results from vector search, with the vector weight (0-1)
	 * @param RankedResults $keyword Results from keyword search, with the keyword weight (0-1)
	 *
	 * @return (array|bool|float|int|mixed|null)[][]
	 *
	 * @psalm-return list<array{chunk_index: 0|mixed, chunk_text: mixed|null,
	 *     combined_score: 0|float, entity_id: mixed, entity_type: mixed,
	 *     in_keyword: bool, in_vector: bool,
	 *     metadata: array<never, never>|mixed, keyword_rank: int|null,
	 *     keyword_score: mixed|null, vector_rank: int|null,
	 *     vector_similarity: mixed|null}>
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md#requirement-the-system-must-execute-vector-queries-via-semantic-knncosine-similarity-and-hybrid-reciprocal-rank-fusion-search
	 */
	public function fuse(RankedResults $vector, RankedResults $keyword): array {
		$combinedScores = $this->addVectorRanks(combinedScores: [], vector: $vector);
		$combinedScores = $this->addKeywordRanks(combinedScores: $combinedScores, keyword: $keyword);

		// Convert to array and sort by combined score.
		$results = array_values($combinedScores);
		usort($results, fn ($a, $b) => $b['combined_score'] <=> $a['combined_score']);

		return $results;
	}//end fuse()

	/**
	 * Add the vector ranks to the fused scores.
	 *
	 * @param array<string, array<string, mixed>> $combinedScores The fused scores so far, keyed by entity.
	 * @param RankedResults                       $vector         The vector results and weight.
	 *
	 * @return array<string, array<string, mixed>> The fused scores.
	 */
	private function addVectorRanks(array $combinedScores, RankedResults $vector): array {
		foreach ($vector->results as $rank => $result) {
			$key = $result['entity_type'] . '_' . $result['entity_id'];

			$combinedScores[$key] ??= $this->vectorEntry(result: $result);

			$combinedScores[$key]['combined_score'] += $vector->weight / (float) (self::RRF_K + (int)$rank + 1);
			$combinedScores[$key]['in_vector']       = true;
			$combinedScores[$key]['vector_rank']     = (int)$rank + 1;
		}//end foreach

		return $combinedScores;
	}//end addVectorRanks()

	/**
	 * Add the keyword ranks to the fused scores.
	 *
	 * @param array<string, array<string, mixed>> $combinedScores The fused scores so far, keyed by entity.
	 * @param RankedResults                       $keyword        The keyword results and weight.
	 *
	 * @return array<string, array<string, mixed>> The fused scores.
	 */
	private function addKeywordRanks(array $combinedScores, RankedResults $keyword): array {
		foreach ($keyword->results as $rank => $result) {
			$key = $result['entity_type'] . '_' . $result['entity_id'];

			$combinedScores[$key] ??= $this->keywordEntry(result: $result);

			$combinedScores[$key]['combined_score'] += $keyword->weight / (float) (self::RRF_K + (int)$rank + 1);
			$combinedScores[$key]['in_keyword']      = true;
			$combinedScores[$key]['keyword_rank']    = (int)$rank + 1;
			$combinedScores[$key]['keyword_score']   = $result['score'] ?? null;
		}//end foreach

		return $combinedScores;
	}//end addKeywordRanks()

	/**
	 * A fused-score entry first seen in the vector results, not yet ranked.
	 *
	 * @param array<string, mixed> $result The vector result.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function vectorEntry(array $result): array {
		return [
			'entity_type' => $result['entity_type'],
			'entity_id' => $result['entity_id'],
			'chunk_index' => $result['chunk_index'],
			'chunk_text' => $result['chunk_text'],
			'metadata' => $result['metadata'],
			'vector_similarity' => $result['similarity'],
			'keyword_score' => null,
		] + self::UNRANKED;
	}//end vectorEntry()

	/**
	 * A fused-score entry first seen in the keyword results, not yet ranked.
	 *
	 * @param array<string, mixed> $result The keyword result.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function keywordEntry(array $result): array {
		return [
			'entity_type' => $result['entity_type'],
			'entity_id' => $result['entity_id'],
			'chunk_index' => $result['chunk_index'] ?? 0,
			'chunk_text' => $result['chunk_text'] ?? null,
			'metadata' => $result['metadata'] ?? [],
			'vector_similarity' => null,
			'keyword_score' => $result['score'] ?? null,
		] + self::UNRANKED;
	}//end keywordEntry()
}//end class
