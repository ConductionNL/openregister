<?php

/**
 * Unit tests for VectorSearchAvailability.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\Search\VectorSearchAvailability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Vector search is available only with LLM enabled and an embedding provider; the model id names both.
 */
#[CoversClass(\OCA\OpenRegister\Service\Search\VectorSearchAvailability::class)]
class VectorSearchAvailabilityTest extends TestCase {

	/**
	 * @param array<string, mixed> $llm The LLM settings.
	 *
	 * @return VectorSearchAvailability
	 */
	private function availability(array $llm): VectorSearchAvailability {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getLLMSettingsOnly')->willReturn($llm);

		return new VectorSearchAvailability($settings, new NullLogger());
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function unavailable(): array {
		return [
			'no settings'       => [[]],
			'disabled'          => [['enabled' => false, 'embeddingProvider' => 'openai']],
			'enabled as string' => [['enabled' => 'true', 'embeddingProvider' => 'openai']],
			'no provider'       => [['enabled' => true]],
			'empty provider'    => [['enabled' => true, 'embeddingProvider' => '']],
			'provider not text' => [['enabled' => true, 'embeddingProvider' => 1]],
		];
	}

	#[DataProvider('unavailable')]
	public function testWithoutAnEnabledEmbeddingProviderItIsUnavailableAndHasNoModel(array $llm): void {
		$availability = $this->availability(llm: $llm);

		$this->assertFalse($availability->isAvailable());
		$this->assertSame('', $availability->embeddingModelId());
	}

	public function testUnreadableSettingsAreLoggedAndMeanUnavailable(): void {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getLLMSettingsOnly')->willThrowException(new RuntimeException('broken'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');

		$availability = new VectorSearchAvailability($settings, $logger);

		$this->assertFalse($availability->isAvailable());
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function models(): array {
		return [
			'fireworks configured' => [['embeddingProvider' => 'fireworks', 'fireworksConfig' => ['embeddingModel' => 'nomic-ai/x']], 'fireworks:nomic-ai/x'],
			'fireworks default'    => [['embeddingProvider' => 'fireworks'], 'fireworks:thenlper/gte-base'],
			'ollama configured'    => [['embeddingProvider' => 'ollama', 'ollamaConfig' => ['model' => 'mxbai']], 'ollama:mxbai'],
			'ollama default'       => [['embeddingProvider' => 'ollama'], 'ollama:nomic-embed-text'],
			'openai configured'    => [
				['embeddingProvider' => 'openai', 'openaiConfig' => ['model' => 'text-embedding-3-small']],
				'openai:text-embedding-3-small',
			],
			'openai default'       => [['embeddingProvider' => 'openai'], 'openai:text-embedding-ada-002'],
			'other provider'       => [['embeddingProvider' => 'mistral'], 'mistral:text-embedding-ada-002'],
		];
	}

	#[DataProvider('models')]
	public function testTheModelIdNamesTheProviderAndItsModel(array $llm, string $modelId): void {
		$availability = $this->availability(llm: ['enabled' => true] + $llm);

		$this->assertTrue($availability->isAvailable());
		$this->assertSame($modelId, $availability->embeddingModelId());
	}
}//end class
