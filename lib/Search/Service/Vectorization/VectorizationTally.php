<?php

/**
 * VectorizationTally
 *
 * The counts of a vectorization run: the result of an empty batch, and one
 * part's counts and errors added to a running tally.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization;

/**
 * Counts of a vectorization run.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class VectorizationTally {

	/**
	 * The result of a batch that found nothing to vectorize.
	 *
	 * @param string $entityType Entity type.
	 *
	 * @return array Vectorization result with zero counts.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function emptyBatch(string $entityType): array {
		return [
			'success' => true,
			'message' => 'No entities found to vectorize',
			'entity_type' => $entityType,
			'total_entities' => 0,
			'total_items' => 0,
			'vectorized' => 0,
			'failed' => 0,
		];
	}//end emptyBatch()

	/**
	 * Add one part's counts and errors to a running tally.
	 *
	 * @param array $tally The running tally.
	 * @param array $part  The part to add.
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function add(array $tally, array $part): array {
		$tally['total_items'] += $part['total_items'];
		$tally['vectorized']  += $part['vectorized'];
		$tally['failed']      += $part['failed'];
		$tally['errors']       = array_merge($tally['errors'], $part['errors']);
		return $tally;
	}//end add()
}//end class
