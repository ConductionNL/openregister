<?php

/**
 * EmbeddingAdministrationInterface: what an administrator does with the stored embeddings.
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

use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingProbe;

/**
 * Statistics, model checks, clearing and a test call for the embeddings.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
interface EmbeddingAdministrationInterface {

	/**
	 * Counts of the stored vectors, by entity type and model.
	 *
	 * @return array The statistics.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function getVectorStats(): array;

	/**
	 * Whether stored vectors were made with another model than the configured one.
	 *
	 * @return array The mismatch report.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function checkEmbeddingModelMismatch(): array;

	/**
	 * Delete every stored embedding.
	 *
	 * @return array The outcome and the number deleted.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function clearAllEmbeddings(): array;

	/**
	 * Generate one embedding with a candidate configuration, without storing it.
	 *
	 * @param EmbeddingProbe $probe The provider, its configuration and the test text.
	 *
	 * @return array The outcome.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function testEmbedding(EmbeddingProbe $probe): array;
}//end interface
