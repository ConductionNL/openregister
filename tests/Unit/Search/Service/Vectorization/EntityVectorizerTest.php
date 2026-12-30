<?php

/**
 * Unit tests for EntityVectorizer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization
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

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\VectorizationStrategyInterface;
use OCA\OpenRegister\Search\Service\Vectorization\EntityVectorizer;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddingsInterface;
use OCA\OpenRegister\Search\Service\Vectorization\VectorizationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One entity's items are embedded serially or in batches, stored, and tallied.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\EntityVectorizer::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVectorFactory::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorChunkPosition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorPayload::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSubject::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\VectorizationRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\VectorizedEntity::class)]
final class EntityVectorizerTest extends TestCase {

	/**
	 * The chunk text of every stored vector.
	 *
	 * @var array<int, string|null>
	 */
	private array $stored = [];

	/**
	 * A strategy whose entity yields the given items.
	 *
	 * @param array<int, array<string, string>> $items The items of the entity.
	 *
	 * @return VectorizationStrategyInterface
	 */
	private function strategy(array $items): VectorizationStrategyInterface {
		$strategy = $this->createMock(originalClassName: VectorizationStrategyInterface::class);
		$strategy->method('getEntityIdentifier')->willReturn('id-1');
		$strategy->method('extractVectorizationItems')->willReturn($items);
		$strategy->method('prepareVectorMetadata')->willReturnCallback(
			static fn (mixed $entity, array $item): array => ['entity_type' => 'object', 'entity_id' => 'id-1', 'chunk_text' => $item['text']]
		);
		return $strategy;
	}//end strategy()

	/**
	 * A vectorizer whose embeddings fail for text "b" and whose batch answers one good and one empty embedding.
	 *
	 * @return EntityVectorizer
	 */
	private function vectorizer(): EntityVectorizer {
		$vectors = $this->createMock(originalClassName: VectorEmbeddingsInterface::class);
		$vectors->method('generateEmbedding')->willReturnCallback(
			static function (string $text): array {
				if ($text === 'b') {
					throw new Exception('no embedding for b');
				}

				return ['embedding' => [1.0], 'model' => 'm', 'dimensions' => 1];
			}
		);
		$vectors->method('generateBatchEmbeddings')->willReturn(
			[
				['embedding' => [1.0], 'model' => 'm', 'dimensions' => 1],
				['embedding' => null, 'error' => 'rate limited'],
			]
		);
		$vectors->method('storeVector')->willReturnCallback(
			function (StoredVector $vector): int {
				$this->stored[] = $vector->chunkText;
				return 1;
			}
		);

		return new EntityVectorizer(vectorService: $vectors, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end vectorizer()

	/**
	 * Serial mode embeds each item on its own and lists the item that failed.
	 *
	 * @return void
	 */
	public function testSerialModeTalliesEachItem(): void {
		$run = new VectorizationRun(strategy: $this->strategy(items: [['text' => 'a'], ['text' => 'b'], ['text' => 'c']]), options: [], entityType: 'object');

		$tally = $this->vectorizer()->vectorize(entity: 'e', run: $run);

		$this->assertSame(
			expected: [
				'total_items' => 3,
				'vectorized' => 2,
				'failed' => 1,
				'errors' => [['entity_id' => 'id-1', 'item_index' => 1, 'error' => 'no embedding for b']],
			],
			actual: [
				'total_items' => $tally['total_items'],
				'vectorized' => $tally['vectorized'],
				'failed' => $tally['failed'],
				'errors' => $tally['errors'],
			]
		);
		$this->assertSame(expected: ['a', 'c'], actual: $this->stored);
	}//end testSerialModeTalliesEachItem()

	/**
	 * Parallel mode asks one batch and stores only the items that came back with an embedding.
	 *
	 * @return void
	 */
	public function testParallelModeStoresOnlyEmbeddedItems(): void {
		$run = new VectorizationRun(
			strategy: $this->strategy(items: [['text' => 'a'], ['text' => 'b']]),
			options: ['mode' => 'parallel', 'batch_size' => 10],
			entityType: 'object'
		);

		$tally = $this->vectorizer()->vectorize(entity: 'e', run: $run);

		$this->assertSame(expected: [2, 1, 1], actual: [$tally['total_items'], $tally['vectorized'], $tally['failed']]);
		$this->assertSame(expected: [['entity_id' => 'id-1', 'item_index' => 1, 'error' => 'rate limited']], actual: $tally['errors']);
		$this->assertSame(expected: ['a'], actual: $this->stored);
	}//end testParallelModeStoresOnlyEmbeddedItems()

	/**
	 * An entity without items is an empty tally and stores nothing.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutItemsIsEmpty(): void {
		$run = new VectorizationRun(strategy: $this->strategy(items: []), options: [], entityType: 'object');

		$this->assertSame(expected: EntityVectorizer::NO_ITEMS, actual: $this->vectorizer()->vectorize(entity: 'e', run: $run));
		$this->assertSame(expected: [], actual: $this->stored);
	}//end testAnEntityWithoutItemsIsEmpty()

	/**
	 * Adding two tallies sums the counts and keeps the errors of both in order.
	 *
	 * @return void
	 */
	public function testAddTallySumsCountsAndKeepsErrors(): void {
		$sum = $this->vectorizer()->addTally(
			tally: ['total_items' => 1, 'vectorized' => 1, 'failed' => 0, 'errors' => [['error' => 'x']]],
			part: ['total_items' => 2, 'vectorized' => 0, 'failed' => 2, 'errors' => [['error' => 'y']]]
		);

		$this->assertSame(expected: ['total_items' => 3, 'vectorized' => 1, 'failed' => 2, 'errors' => [['error' => 'x'], ['error' => 'y']]], actual: $sum);
	}//end testAddTallySumsCountsAndKeepsErrors()
}//end class
