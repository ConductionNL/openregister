<?php

/**
 * Vector Embeddings Coordinator
 *
 * Main entry point for all vector embedding operations.
 * Coordinates handlers for generation, storage, search, and statistics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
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

namespace OCA\OpenRegister\Search\Service\Vectorization;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCP\IDBConnection;

/**
 * VectorModelMismatch
 *
 * Compares the embedding model the settings name with the models stored vectors were made with.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
 */
class VectorModelMismatch {
	/**
	 * Constructor
	 *
	 * @param IDBConnection        $db              Database connection
	 * @param AppSettingsInterface $settingsService The app settings (LLM settings)
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly AppSettingsInterface $settingsService,
	) {
	}//end __construct()

	/**
	 * The model mismatch report: nothing to compare without a configured model or without vectors.
	 *
	 * @return array<string, mixed> The report.
	 */
	public function report(): array {
		$currentModel = $this->configuredEmbeddingModel(settings: $this->settingsService->getLLMSettingsOnly());
		if ($currentModel === null || $currentModel === '') {
			return [
				'has_vectors' => false,
				'mismatch' => false,
				'message' => 'No embedding model configured',
			];
		}

		$totalVectors = $this->countVectors();
		if ($totalVectors === 0) {
			return $this->noVectorsReport(currentModel: $currentModel);
		}

		return $this->modelReport(currentModel: $currentModel, totalVectors: $totalVectors);
	}//end report()

	/**
	 * The mismatch report when a model is configured but no vectors exist yet.
	 *
	 * @param mixed $currentModel The configured model.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function noVectorsReport(mixed $currentModel): array {
		return [
			'has_vectors' => false,
			'mismatch' => false,
			'current_model' => $currentModel,
			'message' => 'No vectors exist yet',
		];
	}//end noVectorsReport()

	/**
	 * The embedding model the configured provider uses, or null.
	 *
	 * @param array<string, mixed> $settings The LLM settings.
	 *
	 * @return mixed The model.
	 */
	private function configuredEmbeddingModel(array $settings): mixed {
		return match ($settings['embeddingProvider'] ?? null) {
			'openai' => $settings['openaiConfig']['model'] ?? null,
			'ollama' => $settings['ollamaConfig']['model'] ?? null,
			'fireworks' => $settings['fireworksConfig']['embeddingModel'] ?? null,
			default => null,
		};
	}//end configuredEmbeddingModel()

	/**
	 * How many vectors are stored.
	 *
	 * @return int The count.
	 */
	public function countVectors(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'total'))
			->from('openregister_vectors');
		$result = $qb->executeQuery();
		$total  = (int)$result->fetchOne();
		$result->closeCursor();

		return $total;
	}//end countVectors()

	/**
	 * How many stored vectors carry no model.
	 *
	 * @return int The count.
	 */
	public function countVectorsWithoutModel(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'null_count'))
			->from('openregister_vectors')
			->where($qb->expr()->isNull('embedding_model'));
		$result = $qb->executeQuery();
		$count  = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countVectorsWithoutModel()

	/**
	 * The distinct models the stored vectors were embedded with.
	 *
	 * @return array<int, mixed> The models.
	 */
	private function distinctEmbeddingModels(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('embedding_model')
			->from('openregister_vectors')
			->where($qb->expr()->isNotNull('embedding_model'));
		$result = $qb->executeQuery();
		$models = [];
		while (($row = $result->fetch()) !== false) {
			$models[] = $row['embedding_model'];
		}

		$result->closeCursor();

		return $models;
	}//end distinctEmbeddingModels()

	/**
	 * The mismatch report over existing vectors: reads the distinct stored
	 * models, then how many vectors carry no model.
	 *
	 * @param mixed $currentModel The configured model.
	 * @param int   $totalVectors How many vectors exist.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function modelReport(mixed $currentModel, int $totalVectors): array {
		$existingModels = $this->distinctEmbeddingModels();
		$nullModelCount = $this->countVectorsWithoutModel();
		$mismatchDetails = array_values(array_filter($existingModels, static fn ($model): bool => $model !== $currentModel));

		return [
			'has_vectors' => true,
			'mismatch' => $mismatchDetails !== [] || $nullModelCount > 0,
			'current_model' => $currentModel,
			'existing_models' => $existingModels,
			'total_vectors' => $totalVectors,
			'null_model_count' => $nullModelCount,
			'mismatched_models' => $mismatchDetails,
			'message' => $this->mismatchMessage(hasMismatch: $mismatchDetails !== [], nullModelCount: $nullModelCount),
		];
	}//end modelReport()

	/**
	 * The message of a mismatch report: several models first, then vectors without a model.
	 *
	 * @param bool $hasMismatch    Whether a stored model differs from the configured one.
	 * @param int  $nullModelCount How many vectors carry no model.
	 *
	 * @return string The message.
	 */
	private function mismatchMessage(bool $hasMismatch, int $nullModelCount): string {
		if ($hasMismatch === true) {
			return 'Multiple embedding models detected. Consider re-embedding all vectors with a single model.';
		}

		if ($nullModelCount > 0) {
			return sprintf('%d vectors have no model information.', $nullModelCount);
		}

		return 'All vectors use the same embedding model.';
	}//end mismatchMessage()
}//end class
