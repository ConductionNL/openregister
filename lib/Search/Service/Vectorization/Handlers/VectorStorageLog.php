<?php

/**
 * Vector Storage Log
 *
 * Log lines of the vector store path, kept out of VectorStorageHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use Psr\Log\LoggerInterface;

/**
 * Writes the debug, info and error lines of storing a vector.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class VectorStorageLog {
	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger PSR-3 logger
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log that a vector is about to be stored.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function storing(StoredVector $vector): void {
		$this->logger->debug(
			message: '[VectorStorageHandler] Storing vector in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				...$this->entityContext(vector: $vector),
				'chunk_index' => $vector->chunkIndex,
				'dimensions' => $vector->dimensions,
			]
		);
	}//end storing()

	/**
	 * Log that a vector was stored.
	 *
	 * @param StoredVector $vector   The vector.
	 * @param int          $vectorId The ID of the inserted row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function stored(StoredVector $vector, int $vectorId): void {
		$this->logger->info(
			message: '[VectorStorageHandler] Vector stored successfully in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'vector_id' => $vectorId,
				...$this->entityContext(vector: $vector),
			]
		);
	}//end stored()

	/**
	 * Log that storing a vector failed.
	 *
	 * @param StoredVector $vector The vector.
	 * @param Exception    $error  The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function storeFailure(StoredVector $vector, Exception $error): void {
		$this->logger->error(
			message: '[VectorStorageHandler] Failed to store vector in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
				...$this->entityContext(vector: $vector),
			]
		);
	}//end storeFailure()

	/**
	 * The entity a vector belongs to, as log context.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return array{entity_type: string, entity_id: string} The context.
	 */
	private function entityContext(StoredVector $vector): array {
		return [
			'entity_type' => $vector->entityType,
			'entity_id' => $vector->entityId,
		];
	}//end entityContext()
}//end class
