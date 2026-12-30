<?php

/**
 * EntityVectorizer: embeds and stores the vectorization items of one entity.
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
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

namespace OCA\OpenRegister\Search\Service\Vectorization;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVectorFactory;
use Psr\Log\LoggerInterface;

/**
 * Embeds the items one entity yields, one by one or in batches, and stores a vector for each.
 *
 * VectorizationService runs the batch over all entities and keeps the totals;
 * this class does the work for one entity and answers its tally.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class EntityVectorizer {
	/**
	 * The counts of an entity, or run, with nothing processed yet.
	 *
	 * @var array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	public const NO_ITEMS = [
		'total_items' => 0,
		'vectorized' => 0,
		'failed' => 0,
		'errors' => [],
	];

	/**
	 * Constructor
	 *
	 * @param VectorEmbeddingsInterface $vectorService Vector embeddings coordinator
	 * @param LoggerInterface           $logger        Logger
	 */
	public function __construct(
		private readonly VectorEmbeddingsInterface $vectorService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Vectorize a single entity
	 *
	 * An entity may produce multiple vectors (e.g., file with multiple chunks).
	 *
	 * @param mixed            $entity Entity to vectorize
	 * @param VectorizationRun $run    Strategy and processing options
	 *
	 * @return ((int|string)[][]|int)[] Processing results
	 *
	 * @psalm-return array{
	 *     total_items: int<0, max>,
	 *     vectorized: int<0, max>,
	 *     failed: int<0, max>,
	 *     errors: list<array{
	 *         entity_id: int|string,
	 *         error: string,
	 *         item_index: array-key
	 *     }>
	 * }
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function vectorize($entity, VectorizationRun $run): array {
		$strategy = $run->strategy;
		$target   = new VectorizedEntity(entity: $entity, strategy: $strategy, entityId: $strategy->getEntityIdentifier($entity));

		// Strategy extracts vectorization items from entity.
		// For objects: usually 1 item (serialized object).
		// For files: N items (one per chunk).
		$items = $strategy->extractVectorizationItems($entity);

		if ($items === []) {
			return self::NO_ITEMS;
		}

		// Batch processing for efficiency; otherwise one item at a time.
		$tally = match ($this->runsInBatches(items: $items, options: $run->options) === true) {
			true => $this->vectorizeInBatches(target: $target, batches: array_chunk($items, $run->options['batch_size'] ?? 50)),
			false => $this->vectorizeEachItem(target: $target, items: $items),
		};

		$tally['total_items'] = count($items);
		return $tally;
	}//end vectorizeEntity()

	/**
	 * Whether an entity's items are embedded in batches: parallel mode, a batch size above one and more than one item.
	 *
	 * @param array $items   The entity's items.
	 * @param array $options Processing options.
	 *
	 * @return bool True for batched embedding.
	 */
	private function runsInBatches(array $items, array $options): bool {
		$mode      = $options['mode'] ?? 'serial';
		$batchSize = $options['batch_size'] ?? 50;

		return $mode === 'parallel' && $batchSize > 1 && count($items) > 1;
	}//end runsInBatches()

	/**
	 * Embed an entity's items in batches and tally them.
	 *
	 * @param VectorizedEntity  $target  The entity, its strategy and identifier.
	 * @param array<int, array> $batches The item batches.
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function vectorizeInBatches(VectorizedEntity $target, array $batches): array {
		$tally = self::NO_ITEMS;
		foreach ($batches as $batch) {
			$tally = $this->addTally(tally: $tally, part: $this->vectorizeItemBatch(target: $target, batch: $batch));
		}

		return $tally;
	}//end vectorizeInBatches()

	/**
	 * Embed an entity's items one at a time and tally them.
	 *
	 * @param VectorizedEntity $target The entity, its strategy and identifier.
	 * @param array            $items  The items.
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function vectorizeEachItem(VectorizedEntity $target, array $items): array {
		$tally = self::NO_ITEMS;
		foreach ($items as $position => $item) {
			$tally = $this->addTally(tally: $tally, part: $this->vectorizeSerially(target: $target, item: [$position, $item]));
		}

		return $tally;
	}//end vectorizeEachItem()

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
	public function addTally(array $tally, array $part): array {
		$tally['total_items'] += $part['total_items'];
		$tally['vectorized']  += $part['vectorized'];
		$tally['failed']      += $part['failed'];
		$tally['errors']       = array_merge($tally['errors'], $part['errors']);
		return $tally;
	}//end addTally()

	/**
	 * Embed and store one item; a failure is one listed error.
	 *
	 * @param VectorizedEntity               $target The entity, its strategy and identifier
	 * @param array{0: int|string, 1: array} $item   The item's index and the item
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function vectorizeSerially(VectorizedEntity $target, array $item): array {
		$part = self::NO_ITEMS;
		try {
			$embeddingData = $this->vectorService->generateEmbedding($item[1]['text']);
			$this->storeVector(target: $target, embedded: ['item' => $item[1], 'embeddingData' => $embeddingData]);
			$part['vectorized'] = 1;
		} catch (\Exception $e) {
			$part = self::itemFailure(
				error: ['entity_id' => $target->entityId, 'item_index' => $item[0], 'error' => $e->getMessage()]
			);
		}

		return $part;
	}//end vectorizeSerially()

	/**
	 * The tally of one item that failed: one failure, with its error entry.
	 *
	 * @param array{entity_id: mixed, item_index: mixed, error: mixed} $error The item's error entry
	 *
	 * @return array The item's tally.
	 */
	private static function itemFailure(array $error): array {
		$part = self::NO_ITEMS;
		$part['failed']   = 1;
		$part['errors'][] = $error;
		return $part;
	}//end itemFailure()

	/**
	 * Embed one batch of items in one request and store each embedding.
	 *
	 * An item without an embedding is a listed failure; a failing request
	 * (or store) counts the whole batch as failed and is only logged.
	 *
	 * @param VectorizedEntity  $target The entity, its strategy and identifier
	 * @param array<int, array> $batch  The items
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function vectorizeItemBatch(VectorizedEntity $target, array $batch): array {
		$part = self::NO_ITEMS;
		try {
			$embeddings = $this->vectorService->generateBatchEmbeddings(array_map(fn (array $item): string => $item['text'], $batch));
			foreach ($batch as $index => $item) {
				$embedded = ['index' => $index, 'item' => $item, 'embeddingData' => ($embeddings[$index] ?? null)];
				$part     = $this->addTally(tally: $part, part: $this->storeBatchItem(target: $target, embedded: $embedded));
			}
		} catch (\Exception $e) {
			$part['failed'] += count($batch);
			$this->logItemBatchFailure(target: $target, error: $e);
		}

		return $part;
	}//end vectorizeItemBatch()

	/**
	 * Log a batch whose request or store failed; its items are already counted as failed.
	 *
	 * @param VectorizedEntity $target The entity, its strategy and identifier
	 * @param \Exception       $error  What went wrong
	 *
	 * @return void
	 */
	private function logItemBatchFailure(VectorizedEntity $target, \Exception $error): void {
		$this->logger->error(
			message: '[EntityVectorizer] Batch processing failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityId' => $target->entityId,
				'error' => $error->getMessage(),
			]
		);
	}//end logItemBatchFailure()

	/**
	 * Store one item of a batch, or list it as failed when it has no embedding.
	 *
	 * @param VectorizedEntity                                     $target   The entity, its strategy and identifier
	 * @param array{index: int, item: array, embeddingData: mixed} $embedded The item, its index and its batch embedding
	 *
	 * @return array{total_items: int, vectorized: int, failed: int, errors: array<int, array<string, mixed>>}
	 */
	private function storeBatchItem(VectorizedEntity $target, array $embedded): array {
		$embeddingData = $embedded['embeddingData'];
		if ($embeddingData !== null && (($embeddingData['embedding'] ?? null) !== null)) {
			$this->storeVector(target: $target, embedded: $embedded);
			return array_replace(self::NO_ITEMS, ['vectorized' => 1]);
		}

		return self::itemFailure(
			error: [
				'entity_id' => $target->entityId,
				'item_index' => $embedded['index'],
				'error' => $this->embeddingError(embeddingData: $embeddingData),
			]
		);
	}//end storeBatchItem()

	/**
	 * The error a batch embedding carries, or the generic message.
	 *
	 * EmbeddingData may contain an 'error' key even if not in the type definition.
	 *
	 * @param mixed $embeddingData The batch embedding entry.
	 *
	 * @return mixed The error.
	 */
	private function embeddingError(mixed $embeddingData): mixed {
		if (is_array($embeddingData) === true && array_key_exists('error', $embeddingData) === true) {
			return $embeddingData['error'];
		}

		return 'Embedding generation failed';
	}//end embeddingError()

	/**
	 * Store a vector using strategy-provided metadata
	 *
	 * @param VectorizedEntity                     $target   Original entity and its strategy
	 * @param array{item: array, embeddingData: array} $embedded The vectorization item (with text) and its embedding result
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function storeVector(VectorizedEntity $target, array $embedded): void {
		$metadata = $target->strategy->prepareVectorMetadata(entity: $target->entity, item: $embedded['item']);
		$this->vectorService->storeVector(vector: (new StoredVectorFactory())->make(metadata: $metadata, embeddingData: $embedded['embeddingData']));
	}//end storeVector()
}//end class
