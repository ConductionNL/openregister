<?php

/**
 * ObjectVectorizer: one page through the object strategy, the count scoped as the strategy reads.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\ObjectVectorizer;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\ObjectVectorizer::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
class ObjectVectorizerTest extends TestCase {

	private VectorizationServiceInterface&MockObject $vectorization;

	private ObjectOperationsInterface&MockObject $objects;

	private ObjectVectorizer $vectorizer;

	protected function setUp(): void {
		parent::setUp();
		$this->vectorization = $this->createMock(VectorizationServiceInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->vectorizer = new ObjectVectorizer($this->vectorization, $this->objects);
	}

	public function testAPageRunsThroughTheObjectStrategyAndAnswersItsCounts(): void {
		$this->vectorization->expects($this->once())
			->method('vectorizeBatch')
			->with('object', ['views' => [2], 'batch_size' => 10, 'offset' => 30])
			->willReturn(['success' => true, 'total_entities' => 10, 'total_items' => 10, 'vectorized' => 8, 'failed' => 2, 'errors' => [['entity_id' => 7]]]);

		$this->assertSame(
			['processed' => 10, 'vectorized' => 8, 'failed' => 2, 'errors' => [['entity_id' => 7]]],
			$this->vectorizer->vectorizeObjects([2], ['batchSize' => 10, 'offset' => 30])
		);
	}

	public function testAnEmptyPageAnswersZeroesAndANonsenseWindowIsClamped(): void {
		$this->vectorization->expects($this->once())
			->method('vectorizeBatch')
			->with('object', ['views' => null, 'batch_size' => 1, 'offset' => 0])
			->willReturn(['success' => true, 'message' => 'No entities found to vectorize', 'total_entities' => 0, 'vectorized' => 0, 'failed' => 0]);

		$this->assertSame(
			['processed' => 0, 'vectorized' => 0, 'failed' => 0, 'errors' => []],
			$this->vectorizer->vectorizeObjects(null, ['batchSize' => 0, 'offset' => -4])
		);
	}

	public function testACountWithoutViewsCountsEveryObjectInsteadOfRefusing(): void {
		// The view guard throws on a required scope without views; null means every object.
		$this->objects->expects($this->once())
			->method('searchObjects')
			->with(
				['_count' => true, '_source' => 'database'],
				false,
				false,
				$this->equalTo(new SearchOptions(views: null, viewScopeRequired: false))
			)
			->willReturn(7);

		$this->assertSame(7, $this->vectorizer->countObjects(null));
	}

	public function testTheCountIsScopedAsTheStrategyReadsItsPages(): void {
		$this->objects->expects($this->once())
			->method('searchObjects')
			->with(
				['_count' => true, '_source' => 'database'],
				false,
				false,
				$this->equalTo(new SearchOptions(views: ['v'], viewScopeRequired: true))
			)
			->willReturn(42);

		$this->assertSame(42, $this->vectorizer->countObjects(['v']));
	}

	public function testAListAnsweredForTheCountIsCounted(): void {
		$this->objects->method('searchObjects')->willReturn([new \stdClass(), new \stdClass()]);

		$this->assertSame(2, $this->vectorizer->countObjects(null));
	}

	public function testAViewThatCannotBeAppliedFailsTheCount(): void {
		$this->objects->method('searchObjects')->willThrowException(new \RuntimeException('view gone'));

		$this->expectException(\RuntimeException::class);
		$this->vectorizer->countObjects(['gone']);
	}
}//end class
