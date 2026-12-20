<?php

/**
 * VectorizationLog
 *
 * The log lines of a vectorization run: processing, batch completed, batch
 * failed, entity failed. Messages keep the VectorizationService prefix.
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

use Psr\Log\LoggerInterface;

/**
 * Writes the log lines of a vectorization run.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class VectorizationLog {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log a batch that failed after its strategy was found.
	 *
	 * @param string     $entityType Entity type.
	 * @param \Exception $error      The failure, rethrown by the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function batchFailure(string $entityType, \Exception $error): void {
		$this->logger->error(
			message: '[VectorizationService] Batch vectorization failed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entityType' => $entityType, 'error' => $error->getMessage()]
		);
	}//end batchFailure()

	/**
	 * Log the start of processing a run's entities.
	 *
	 * @param string $entityType  Entity type
	 * @param int    $entityCount How many entities the run holds
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function processing(string $entityType, int $entityCount): void {
		$this->logger->info(
			message: '[VectorizationService] Processing entities',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'entityCount' => $entityCount,
			]
		);
	}//end processing()

	/**
	 * Log a completed batch with its counts.
	 *
	 * @param string $entityType Entity type
	 * @param array  $tally      The batch's tally, with how many entities it held
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function batchCompleted(string $entityType, array $tally): void {
		$this->logger->info(
			message: '[VectorizationService] Batch vectorization completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'totalEntities' => $tally['total_entities'],
				'totalItems' => $tally['total_items'],
				'vectorized' => $tally['vectorized'],
				'failed' => $tally['failed'],
			]
		);
	}//end batchCompleted()

	/**
	 * Log an entity that could not be vectorized.
	 *
	 * @param string                                  $entityType Entity type
	 * @param array{entityId: mixed, error: string} $failure    The entity's id and the error
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function entityFailure(string $entityType, array $failure): void {
		$this->logger->error(
			message: '[VectorizationService] Failed to vectorize entity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => $entityType,
				'entityId' => $failure['entityId'],
				'error' => $failure['error'],
			]
		);
	}//end entityFailure()
}//end class
