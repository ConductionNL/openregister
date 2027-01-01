<?php

/**
 * VectorEmbeddingsInterface: the public surface of VectorEmbeddings, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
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
 * Every public method of VectorEmbeddings. Callers depend on this interface, not on the class.
 *
 * It is the union of VectorEmbeddingGenerationInterface (generate, batch and test embeddings) and
 * VectorStoreSearchInterface (store vectors, semantic and hybrid search, statistics, model mismatch and
 * clearing).
 */
interface VectorEmbeddingsInterface extends VectorEmbeddingGenerationInterface, VectorStoreSearchInterface {
}//end interface
