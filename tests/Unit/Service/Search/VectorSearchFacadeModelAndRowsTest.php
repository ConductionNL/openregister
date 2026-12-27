<?php

/**
 * VectorSearchFacade: the Ollama model id, settings that fail after the availability check, and junk metadata.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use OCA\OpenRegister\Service\Search\VectorResultFilter;
use OCA\OpenRegister\Service\Search\VectorSearchAvailability;
use OCA\OpenRegister\Service\Search\VectorSearchFacade;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Search\VectorSearchFacade
 * @covers \OCA\OpenRegister\Service\Search\VectorSearchAvailability
 */
final class VectorSearchFacadeModelAndRowsTest extends TestCase {

	/**
	 * A facade over the given settings and filter.
	 *
	 * @param AppSettingsInterface $settings The settings
	 * @param VectorResultFilter|null  $filter   The result filter
	 *
	 * @return VectorSearchFacade
	 */
	private function facade(AppSettingsInterface $settings, ?VectorResultFilter $filter=null): VectorSearchFacade {
		return new VectorSearchFacade(
			$this->createMock(VectorizationServiceInterface::class),
			($filter ?? $this->createMock(VectorResultFilter::class)),
			$this->createMock(ChunkMapperInterface::class),
			new VectorSearchAvailability($settings, $this->createMock(LoggerInterface::class))
		);
	}//end facade()

	/**
	 * An Ollama provider names its configured model.
	 *
	 * @return void
	 */
	public function testOllamaNamesItsModel(): void {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getLLMSettingsOnly')->willReturn(['enabled' => true, 'embeddingProvider' => 'ollama', 'ollamaConfig' => ['model' => 'mxbai-embed-large']]);

		$this->assertSame('ollama:mxbai-embed-large', $this->facade($settings)->embeddingModelId());
	}//end testOllamaNamesItsModel()

	/**
	 * A provider the facade does not know falls back to the default embedding model.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderUsesTheDefaultModel(): void {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getLLMSettingsOnly')->willReturn(['enabled' => true, 'embeddingProvider' => 'mistral']);

		$this->assertSame('mistral:text-embedding-ada-002', $this->facade($settings)->embeddingModelId());
	}//end testAnUnknownProviderUsesTheDefaultModel()

	/**
	 * Settings that cannot be read on the second look leave the model id empty.
	 *
	 * @return void
	 */
	public function testSettingsFailingAfterTheAvailabilityCheckGiveNoModel(): void {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->expects($this->exactly(2))->method('getLLMSettingsOnly')->willReturnOnConsecutiveCalls(
			['enabled' => true, 'embeddingProvider' => 'openai'],
			$this->throwException(new RuntimeException('settings gone'))
		);

		$this->assertSame('', $this->facade($settings)->embeddingModelId());
	}//end testSettingsFailingAfterTheAvailabilityCheckGiveNoModel()

	/**
	 * Metadata that is no array becomes an empty map on the row.
	 *
	 * @return void
	 */
	public function testJunkMetadataBecomesEmpty(): void {
		$hit    = ['entity_id' => 4, 'entity_type' => 'object', 'chunk_text' => 'tekst', 'similarity' => 0.75, 'metadata' => 'junk'];
		$filter = $this->createMock(VectorResultFilter::class);
		$filter->method('inViews')->willReturnArgument(0);
		$filter->method('readable')->willReturnArgument(0);

		$rows = (new \ReflectionMethod(VectorSearchFacade::class, 'rows'))
			->invoke($this->facade($this->createMock(AppSettingsInterface::class), $filter), [$hit], [], 10, 'similarity');

		$this->assertSame(
			[['entity_id' => 4, 'entity_type' => 'object', 'chunk_text' => 'tekst', 'similarity' => 0.75, 'metadata' => []]],
			$rows
		);
	}//end testJunkMetadataBecomesEmpty()
}//end class
