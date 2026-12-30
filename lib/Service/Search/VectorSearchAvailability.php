<?php

/**
 * OpenRegister VectorSearchAvailability
 *
 * PUBLIC API — stable cross-app contract, like ToolRegistryFacade. Other apps
 * (hermiq `vector-rag`, buildiq) call these four methods by this class name.
 * A change to a signature or to the row shape needs an OpenSpec change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether vector search can answer, and which embedding model it uses, read from the LLM settings.
 *
 * Split out of VectorSearchFacade (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class VectorSearchAvailability {
	/**
	 * Constructor.
	 *
	 * @param AppSettingsInterface $settings Whether an embedding provider is configured.
	 * @param LoggerInterface      $logger   Logs why vector search reports itself unavailable.
	 */
	public function __construct(
		private readonly AppSettingsInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether vector search can answer: LLM features on and an embedding provider set.
	 *
	 * False lets a caller keep its own keyword search.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function isAvailable(): bool {
		try {
			$llm = $this->settings->getLLMSettingsOnly();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[VectorSearchFacade] LLM settings unreadable, vector search unavailable',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return false;
		}

		$provider = ($llm['embeddingProvider'] ?? null);

		return ($llm['enabled'] ?? false) === true && is_string($provider) === true && $provider !== '';
	}//end isAvailable()

	/**
	 * The id of the model embeddings are made with now: `<provider>:<model>`.
	 *
	 * Vectors from two models cannot be compared, so a consumer that caches
	 * embeddings (hermiq's tool search) keys its cache on this. The model is the
	 * one the embedding service uses for the configured provider, its default
	 * included. Empty while no embedding provider is available.
	 *
	 * @return string The model id, or '' when vector search is unavailable.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function embeddingModelId(): string {
		if ($this->isAvailable() === false) {
			return '';
		}

		try {
			$llm = $this->settings->getLLMSettingsOnly();
		} catch (Throwable $e) {
			return '';
		}

		return self::modelIdOf(llm: $llm);
	}//end embeddingModelId()

	/**
	 * The `<provider>:<model>` id of the embedding model the LLM settings configure.
	 *
	 * @param array<string, mixed> $llm The LLM settings.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private static function modelIdOf(array $llm): string {
		$provider = (string)$llm['embeddingProvider'];
		$model    = match ($provider) {
			'fireworks' => $llm['fireworksConfig']['embeddingModel'] ?? 'thenlper/gte-base',
			'ollama' => $llm['ollamaConfig']['model'] ?? 'nomic-embed-text',
			'openai' => $llm['openaiConfig']['model'] ?? 'text-embedding-ada-002',
			default => 'text-embedding-ada-002',
		};

		return $provider . ':' . (string)$model;
	}//end modelIdOf()
}//end class
