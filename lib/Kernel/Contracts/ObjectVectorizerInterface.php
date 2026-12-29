<?php

/**
 * ObjectVectorizerInterface: vectorizes objects in pages and counts what a run covers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Vectorizes objects one page at a time and counts the objects a run covers.
 *
 * The object endpoints reach vectorization through this contract instead of
 * ObjectService, which cannot hold the vectorizer: the vectorizer reads its
 * objects through ObjectService. Implemented by Search\Service\ObjectVectorizer.
 */
interface ObjectVectorizerInterface {

	/**
	 * Vectorize one page of objects.
	 *
	 * @param array|null                            $views The view ids to limit the run to, null for every object
	 * @param array{batchSize: int, offset: int} $page  The number of objects in the page, and the number of
	 *                                                  objects earlier pages covered
	 *
	 * @return array{processed: int, vectorized: int, failed: int, errors: array} The counts of the page
	 *
	 * @throws \Exception If a view cannot be applied or vectorization fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function vectorizeObjects(?array $views, array $page): array;

	/**
	 * The number of objects a run over the views covers.
	 *
	 * @param array|null $views The view ids to limit the count to, null for every object
	 *
	 * @return int The number of objects
	 *
	 * @throws \Exception If a view cannot be applied
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function countObjects(?array $views): int;
}//end interface
