<?php

/**
 * VectorModelMismatch: whether the stored vectors were made by the configured embedding model.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the vector model mismatch report.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Search\Service\Vectorization\VectorModelMismatch;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The queries are answered in order: the total, the distinct models, the vectors without a model.
 */
class VectorModelMismatchTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private AppSettingsInterface&MockObject $settings;

	private VectorModelMismatch $mismatch;

	protected function setUp(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		$this->settings = $this->createMock(AppSettingsInterface::class);
		$this->mismatch = new VectorModelMismatch(db: $db, settingsService: $this->settings);
	}

	private function configure(array $llm): void {
		$this->settings->method('getLLMSettingsOnly')->willReturn($llm);
	}

	/**
	 * Each provider keeps its embedding model under its own key.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function providers(): array {
		return [
			'openai' => [['embeddingProvider' => 'openai', 'openaiConfig' => ['model' => 'text-embedding-3-small']], 'text-embedding-3-small'],
			'ollama' => [['embeddingProvider' => 'ollama', 'ollamaConfig' => ['model' => 'nomic-embed-text']], 'nomic-embed-text'],
			'fireworks' => [['embeddingProvider' => 'fireworks', 'fireworksConfig' => ['embeddingModel' => 'nomic-ai/v1.5', 'model' => 'chat']], 'nomic-ai/v1.5'],
		];
	}

	/**
	 * @param array<string, mixed> $llm   The LLM settings.
	 * @param string               $model The model they configure.
	 */
	#[DataProvider('providers')]
	public function testTheConfiguredModelIsReadPerProvider(array $llm, string $model): void {
		$this->configure($llm);
		$this->queuedRows = [[['total' => 0]]];

		$this->assertSame(
			['has_vectors' => false, 'mismatch' => false, 'current_model' => $model, 'message' => 'No vectors exist yet'],
			$this->mismatch->report()
		);
	}

	public function testWithoutAModelNothingIsCounted(): void {
		$this->configure(['embeddingProvider' => 'unknown', 'openaiConfig' => ['model' => 'x']]);

		$this->assertSame(
			['has_vectors' => false, 'mismatch' => false, 'message' => 'No embedding model configured'],
			$this->mismatch->report()
		);
		$this->assertSame(0, $this->builderCount);
	}

	public function testAnEmptyModelCountsAsNotConfigured(): void {
		$this->configure(['embeddingProvider' => 'openai', 'openaiConfig' => ['model' => '']]);

		$this->assertSame('No embedding model configured', $this->mismatch->report()['message']);
	}

	public function testVectorsAllFromTheConfiguredModelDoNotMismatch(): void {
		$this->configure(['embeddingProvider' => 'openai', 'openaiConfig' => ['model' => 'm1']]);
		$this->queuedRows = [[['total' => 40]], [['embedding_model' => 'm1']], [['null_count' => 0]]];

		$report = $this->mismatch->report();

		$this->assertTrue($report['has_vectors']);
		$this->assertFalse($report['mismatch']);
		$this->assertSame(40, $report['total_vectors']);
		$this->assertSame(['m1'], $report['existing_models']);
		$this->assertSame([], $report['mismatched_models']);
		$this->assertSame(0, $report['null_model_count']);
		$this->assertSame('All vectors use the same embedding model.', $report['message']);
	}

	public function testVectorsFromAnotherModelMismatch(): void {
		$this->configure(['embeddingProvider' => 'openai', 'openaiConfig' => ['model' => 'm1']]);
		$this->queuedRows = [[['total' => 40]], [['embedding_model' => 'm1'], ['embedding_model' => 'm0']], [['null_count' => 3]]];

		$report = $this->mismatch->report();

		$this->assertTrue($report['mismatch']);
		$this->assertSame(['m1', 'm0'], $report['existing_models']);
		$this->assertSame(['m0'], $report['mismatched_models']);
		$this->assertSame(3, $report['null_model_count']);
		$this->assertSame('Multiple embedding models detected. Consider re-embedding all vectors with a single model.', $report['message']);
	}

	public function testVectorsWithoutModelInformationMismatch(): void {
		$this->configure(['embeddingProvider' => 'ollama', 'ollamaConfig' => ['model' => 'm1']]);
		$this->queuedRows = [[['total' => 10]], [['embedding_model' => 'm1']], [['null_count' => 4]]];

		$report = $this->mismatch->report();

		$this->assertTrue($report['mismatch']);
		$this->assertSame('4 vectors have no model information.', $report['message']);
	}

	public function testTheCountsReadTheVectorsTable(): void {
		$this->queuedRows = [[['total' => '7']], [['null_count' => '2']]];

		$this->assertSame(7, $this->mismatch->countVectors());
		$this->assertSame(2, $this->mismatch->countVectorsWithoutModel());
		$log = implode("\n", $this->queryLog);
		$this->assertStringContainsString('#1 from(openregister_vectors, NULL)', $log);
		$this->assertStringContainsString('#2 where(isNull(embedding_model))', $log);
	}
}
