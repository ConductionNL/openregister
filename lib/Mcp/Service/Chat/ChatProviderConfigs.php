<?php

/**
 * OpenRegister chat provider configurations
 *
 * Builds the LLPhant configuration for the title and summary prompts of a conversation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

use Exception;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;

/**
 * Builds the provider configuration for the prompts a conversation sends for its title and summary.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatProviderConfigs {
	/**
	 * Summary refusal (message, code) per provider when its URL or API key is missing
	 *
	 * @var array<string, array{0: string, 1: int}>
	 */
	private const MISSING_SUMMARY_CREDENTIAL = [
		'ollama' => ['Ollama URL not configured', 0],
		'openai' => ['OpenAI API key not configured', 503],
		'fireworks' => ['Fireworks AI API key not configured', 503],
	];

	/**
	 * Build the LLM configuration used for title generation.
	 *
	 * @param mixed $chatProvider Configured chat provider.
	 * @param array $llmConfig    LLM settings.
	 *
	 * @return OllamaConfig|OpenAIConfig|null Null when the title must fall back
	 */
	public function titleConfig(mixed $chatProvider, array $llmConfig): OllamaConfig|OpenAIConfig|null {
		// Try to use configured LLM, fallback if not available.
		if (empty($chatProvider) === true || $this->isKnownProvider(chatProvider: $chatProvider) === false) {
			return null;
		}

		$config = $this->buildProviderConfig(chatProvider: $chatProvider, llmConfig: $llmConfig);
		if ($config !== null) {
			// Through modelOptions, NOT a property: OpenAIChat reads
			// $config->modelOptions and nothing in LLPhant reads a
			// temperature property, so the old form was discarded silently.
			$config->modelOptions['temperature'] = 0.7;
		}

		return $config;
	}//end titleConfig()

	/**
	 * Whether the provider is one this handler can configure.
	 *
	 * @param mixed $chatProvider Configured chat provider.
	 *
	 * @return bool
	 */
	private function isKnownProvider(mixed $chatProvider): bool {
		return in_array($chatProvider, ['ollama', 'openai', 'fireworks'], true);
	}//end isKnownProvider()

	/**
	 * Build the provider configuration for a known provider.
	 *
	 * @param string $chatProvider One of ollama, openai or fireworks.
	 * @param array  $llmConfig    LLM settings.
	 *
	 * @return OllamaConfig|OpenAIConfig|null Null when the provider's URL or API key is missing
	 */
	private function buildProviderConfig(string $chatProvider, array $llmConfig): OllamaConfig|OpenAIConfig|null {
		return match ($chatProvider) {
			'ollama' => $this->buildOllamaConfig(llmConfig: $llmConfig),
			'openai' => $this->buildOpenAiConfig(llmConfig: $llmConfig),
			default => $this->buildFireworksConfig(llmConfig: $llmConfig),
		};
	}//end buildProviderConfig()

	/**
	 * Build the native Ollama configuration.
	 *
	 * @param array $llmConfig LLM settings.
	 *
	 * @return OllamaConfig|null Null when no URL is configured
	 */
	private function buildOllamaConfig(array $llmConfig): ?OllamaConfig {
		$ollamaConfig = $llmConfig['ollamaConfig'] ?? [];
		if (empty($ollamaConfig['url']) === true) {
			return null;
		}

		// Use native Ollama configuration.
		$config = new OllamaConfig();
		$config->url = rtrim($ollamaConfig['url'], '/') . '/api/';
		$config->model = $ollamaConfig['chatModel'] ?? 'llama2';

		return $config;
	}//end buildOllamaConfig()

	/**
	 * Build the OpenAI configuration.
	 *
	 * @param array $llmConfig LLM settings.
	 *
	 * @return OpenAIConfig|null Null when no API key is configured
	 */
	private function buildOpenAiConfig(array $llmConfig): ?OpenAIConfig {
		$openaiConfig = $llmConfig['openaiConfig'] ?? [];
		if (empty($openaiConfig['apiKey']) === true) {
			return null;
		}

		$config = new OpenAIConfig();
		$config->apiKey = $openaiConfig['apiKey'];
		$config->model = 'gpt-4o-mini';

		return $config;
	}//end buildOpenAiConfig()

	/**
	 * Build the Fireworks (OpenAI-compatible) configuration.
	 *
	 * @param array $llmConfig LLM settings.
	 *
	 * @return OpenAIConfig|null Null when no API key is configured
	 */
	private function buildFireworksConfig(array $llmConfig): ?OpenAIConfig {
		$fireworksConfig = $llmConfig['fireworksConfig'] ?? [];
		if (empty($fireworksConfig['apiKey']) === true) {
			return null;
		}

		$config = new OpenAIConfig();
		$config->apiKey = $fireworksConfig['apiKey'];
		$config->model = 'accounts/fireworks/models/llama-v3p1-8b-instruct';
		$config->url = FireworksBaseUrl::of(fireworksConfig: $fireworksConfig);

		return $config;
	}//end buildFireworksConfig()

	/**
	 * Build the LLM configuration for summarization.
	 *
	 * Unknown providers get a default OpenAIConfig; a known provider without
	 * its URL or API key is refused.
	 *
	 * @param mixed $chatProvider Configured chat provider.
	 * @param array $llmConfig    LLM settings.
	 *
	 * @return OllamaConfig|OpenAIConfig
	 *
	 * @throws Exception When a known provider is missing its URL or API key
	 */
	public function summaryConfig(mixed $chatProvider, array $llmConfig): OllamaConfig|OpenAIConfig {
		if ($this->isKnownProvider(chatProvider: $chatProvider) === false) {
			return new OpenAIConfig();
		}

		$config = $this->buildProviderConfig(chatProvider: $chatProvider, llmConfig: $llmConfig);
		if ($config === null) {
			[$message, $code] = self::MISSING_SUMMARY_CREDENTIAL[$chatProvider];
			throw new Exception($message, $code);
		}

		return $config;
	}//end summaryConfig()
}//end class
