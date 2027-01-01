<?php

/**
 * VectorEmbeddingRuns: one embedding with a custom config, a provider probe, a batch, and the semantic and hybrid searches.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use LLPhant\Embeddings\EmbeddingGenerator\EmbeddingGeneratorInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\EmbeddingProbe;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\EmbeddingGeneratorHandler;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\KeywordFusion;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorEmbeddingHandlers;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorQuery;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSearchHandler;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStatsHandler;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStorageHandlerInterface;
use OCA\OpenRegister\Search\Service\Vectorization\HybridSearchRequest;
use OCA\OpenRegister\Search\Service\Vectorization\SemanticSearchRequest;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddingRuns;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class VectorEmbeddingRunsTest extends TestCase {

	/**
	 * Hands out the embedding generator for a config.
	 *
	 * @var EmbeddingGeneratorHandler&MockObject
	 */
	private EmbeddingGeneratorHandler&MockObject $generators;

	/**
	 * Runs the vector searches.
	 *
	 * @var VectorSearchHandler&MockObject
	 */
	private VectorSearchHandler&MockObject $search;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->generators = $this->createMock(EmbeddingGeneratorHandler::class);
		$this->search = $this->createMock(VectorSearchHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function runs(): VectorEmbeddingRuns {
		return new VectorEmbeddingRuns(
			new VectorEmbeddingHandlers(
				$this->generators,
				$this->createMock(VectorStorageHandlerInterface::class),
				$this->search,
				$this->createMock(VectorStatsHandler::class)
			),
			$this->logger
		);
	}

	/**
	 * A generator that answers each text from the map, or throws its message when the map holds an Exception.
	 *
	 * @param array<string, array<int, float>|Exception> $answers The answers per text.
	 *
	 * @return EmbeddingGeneratorInterface
	 */
	private function generator(array $answers): EmbeddingGeneratorInterface {
		$generator = $this->createMock(EmbeddingGeneratorInterface::class);
		$generator->method('embedText')->willReturnCallback(
			static function (string $text) use ($answers): array {
				if ($answers[$text] instanceof Exception) {
					throw $answers[$text];
				}
				return $answers[$text];
			}
		);
		return $generator;
	}

	public function testEmbedNormalisesTheConfigAndReturnsTheVector(): void {
		$this->generators->expects($this->once())
			->method('getGenerator')
			->with(['provider' => 'ollama', 'model' => 'nomic', 'api_key' => null, 'base_url' => 'http://ollama:11434'])
			->willReturn($this->generator(['hello' => [0.1, 0.2]]));

		$vector = $this->runs()->embed('hello', ['provider' => 'ollama', 'model' => 'nomic', 'url' => 'http://ollama:11434']);

		$this->assertSame([0.1, 0.2], $vector);
	}

	public function testBaseUrlWinsOverUrlAndTheApiKeyIsPassedOn(): void {
		$this->generators->expects($this->once())
			->method('getGenerator')
			->with(['provider' => 'openai', 'model' => 'small', 'api_key' => 'sk', 'base_url' => 'https://a'])
			->willReturn($this->generator(['x' => [1.0]]));

		$this->runs()->embed('x', ['provider' => 'openai', 'model' => 'small', 'apiKey' => 'sk', 'baseUrl' => 'https://a', 'url' => 'https://b']);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function unusableConfigs(): array {
		return [
			'no provider' => [['provider' => '', 'model' => 'm'], 'Embedding generation failed: Provider is required'],
			'no model' => [['provider' => 'ollama'], 'Embedding generation failed: Model is required'],
			'openai without a key' => [['provider' => 'openai', 'model' => 'm'], 'Embedding generation failed: API key is required for openai'],
			'fireworks without a key' => [['provider' => 'fireworks', 'model' => 'm'], 'Embedding generation failed: API key is required for fireworks'],
		];
	}

	/**
	 * @param array<string, mixed> $config   The config.
	 * @param string               $expected The message.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('unusableConfigs')]
	public function testAnUnusableConfigIsRefusedBeforeAGeneratorIsBuilt(array $config, string $expected): void {
		$this->generators->expects($this->never())->method('getGenerator');
		$this->logger->expects($this->once())->method('error');

		$this->expectExceptionMessage($expected);

		$this->runs()->embed('text', $config);
	}

	public function testAKeylessProviderThatNeedsNoKeyIsAccepted(): void {
		$this->generators->method('getGenerator')->willReturn($this->generator(['t' => [0.5]]));

		$this->assertSame([0.5], $this->runs()->embed('t', ['provider' => 'ollama', 'model' => 'm']));
	}

	public function testAGeneratorFailureIsWrapped(): void {
		$this->generators->method('getGenerator')->willReturn($this->generator(['t' => new Exception('timeout')]));

		$this->expectExceptionMessage('Embedding generation failed: timeout');

		$this->runs()->embed('t', ['provider' => 'ollama', 'model' => 'm']);
	}

	public function testASuccessfulProbeReportsTheVectorLengthAndAFiveValueSample(): void {
		$this->generators->method('getGenerator')->willReturn($this->generator(['Hallo.' => [1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0]]));

		$report = $this->runs()->probe(new EmbeddingProbe('ollama', ['model' => 'nomic'], 'Hallo.'));

		$this->assertSame(
			[
				'success' => true,
				'message' => 'Embedding test successful',
				'data' => [
					'provider' => 'ollama',
					'model' => 'nomic',
					'vectorLength' => 7,
					'sampleValues' => [1.0, 2.0, 3.0, 4.0, 5.0],
					'testText' => 'Hallo.',
				],
			],
			$report
		);
	}

	public function testAFailedProbeReportsTheErrorInsteadOfThrowing(): void {
		$report = $this->runs()->probe(new EmbeddingProbe('openai', ['model' => 'small']));

		$this->assertSame(
			[
				'success' => false,
				'error' => 'Embedding generation failed: API key is required for openai',
				'message' => 'Failed to generate embedding: Embedding generation failed: API key is required for openai',
			],
			$report
		);
	}

	public function testABatchEmbedsEveryTextAndKeepsGoingPastAFailure(): void {
		$this->generators->expects($this->once())->method('getGenerator')
			->willReturn($this->generator(['a' => [0.1, 0.2, 0.3], 'b' => new Exception('too long'), 'c' => [0.4]]));
		$this->logger->expects($this->once())->method('warning');
		$completed = null;
		$this->logger->method('info')->willReturnCallback(
			function (string $message, array $context = []) use (&$completed): void {
				if (str_contains($message, 'completed') === true) {
					$completed = $context;
				}
			}
		);

		$results = $this->runs()->batch(['a', 'b', 'c'], ['provider' => 'ollama', 'model' => 'nomic']);

		$this->assertSame(
			[
				['embedding' => [0.1, 0.2, 0.3], 'model' => 'nomic', 'dimensions' => 3],
				['embedding' => null, 'model' => 'nomic', 'dimensions' => 0, 'error' => 'too long'],
				['embedding' => [0.4], 'model' => 'nomic', 'dimensions' => 1],
			],
			$results
		);
		$this->assertSame([3, 2, 1], [$completed['total'], $completed['successful'], $completed['failed']]);
	}

	public function testABatchWithoutAGeneratorFails(): void {
		$this->generators->method('getGenerator')->willThrowException(new Exception('unknown provider'));

		$this->expectExceptionMessage('Batch embedding generation failed: unknown provider');

		$this->runs()->batch(['a'], ['provider' => 'x', 'model' => 'm']);
	}

	public function testSemanticSearchesWithTheRequestsLimitAndFilters(): void {
		$this->search->expects($this->once())->method('semanticSearch')->willReturnCallback(
			function (VectorQuery $query): array {
				$this->assertSame([0.3], $query->embedding);
				$this->assertSame(7, $query->limit);
				$this->assertSame(['schema' => 4], $query->filters);
				return [['id' => 1]];
			}
		);

		$this->assertSame([['id' => 1]], $this->runs()->semantic(new SemanticSearchRequest('q', 7, ['schema' => 4]), [0.3]));
	}

	public function testHybridFusesTheKeywordResultsWithTheVectorQuery(): void {
		$request = (new HybridSearchRequest('q', [['id' => 'k']], 15, ['keyword' => 0.3, 'vector' => 0.7]))->withFilters(['register' => 2]);
		$this->search->expects($this->once())->method('hybridSearch')->willReturnCallback(
			function (VectorQuery $query, KeywordFusion $keyword): array {
				$this->assertSame([0.9], $query->embedding);
				$this->assertSame(15, $query->limit);
				$this->assertSame(['register' => 2], $query->filters);
				$this->assertSame([['id' => 'k']], $keyword->results);
				$this->assertSame(['keyword' => 0.3, 'vector' => 0.7], $keyword->weights);
				return ['results' => []];
			}
		);

		$this->assertSame(['results' => []], $this->runs()->hybrid($request, [0.9]));
	}
}
