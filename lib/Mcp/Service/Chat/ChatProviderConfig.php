<?php

/**
 * The LLPhant chat configuration for the configured provider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

use Exception;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;
use OCA\OpenRegister\Mcp\Db\Agent;

/**
 * Builds the Ollama, OpenAI or Fireworks configuration a chat runs with, from the LLM
 * settings and the agent's model and temperature.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatProviderConfig {

	/**
	 * Build the LLPhant configuration for the chat provider.
	 *
	 * Ollama uses its own native config and chat class; OpenAI and Fireworks
	 * (an OpenAI-compatible API) use OpenAIConfig.
	 *
	 * @param array      $llmConfig The LLM settings.
	 * @param Agent|null $agent     Agent configuration, for its model and temperature.
	 *
	 * @return OllamaConfig|OpenAIConfig The provider configuration.
	 *
	 * @throws Exception When the provider is unsupported or misses its URL or API key.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function build(array $llmConfig, ?Agent $agent): OllamaConfig|OpenAIConfig {
		$chatProvider = $llmConfig['chatProvider'];
		$config = match ($chatProvider) {
			'ollama' => $this->ollamaConfig(ollamaConfig: ($llmConfig['ollamaConfig'] ?? []), agent: $agent),
			'openai' => $this->openAIConfig(openaiConfig: ($llmConfig['openaiConfig'] ?? []), agent: $agent),
			'fireworks' => $this->fireworksConfig(fireworksConfig: ($llmConfig['fireworksConfig'] ?? []), agent: $agent),
			default => throw new Exception("Unsupported chat provider: {$chatProvider}"),
		};

		// Through modelOptions, NOT a property: the chat classes read
		// $config->modelOptions and send it as the API arguments, and nothing
		// in LLPhant reads a temperature property.
		if ($agent?->getTemperature() !== null) {
			$config->modelOptions['temperature'] = $agent->getTemperature();
		}

		return $config;
	}//end build()

	/**
	 * Build the native Ollama configuration.
	 *
	 * @param array      $ollamaConfig The Ollama settings.
	 * @param Agent|null $agent        Agent configuration, for its model.
	 *
	 * @return OllamaConfig The configuration.
	 *
	 * @throws Exception When the Ollama URL is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function ollamaConfig(array $ollamaConfig, ?Agent $agent): OllamaConfig {
		if (empty($ollamaConfig['url']) === true) {
			throw new Exception('Ollama URL is not configured');
		}

		$config = new OllamaConfig();
		$config->url = rtrim($ollamaConfig['url'], '/') . '/api/';
		$config->model = $this->chatModel(agent: $agent, default: ($ollamaConfig['chatModel'] ?? 'llama2'));
		return $config;
	}//end ollamaConfig()

	/**
	 * Build the OpenAI configuration.
	 *
	 * LLPhant has no organization support of any kind, so no organization id is set.
	 *
	 * @param array      $openaiConfig The OpenAI settings.
	 * @param Agent|null $agent        Agent configuration, for its model.
	 *
	 * @return OpenAIConfig The configuration.
	 *
	 * @throws Exception When the OpenAI API key is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function openAIConfig(array $openaiConfig, ?Agent $agent): OpenAIConfig {
		$config = new OpenAIConfig();
		if (empty($openaiConfig['apiKey']) === true) {
			throw new Exception('OpenAI API key is not configured', 503);
		}

		$config->apiKey = $openaiConfig['apiKey'];
		$config->model = $this->chatModel(agent: $agent, default: ($openaiConfig['chatModel'] ?? 'gpt-4o-mini'));
		return $config;
	}//end openAIConfig()

	/**
	 * Build the configuration for the OpenAI-compatible Fireworks AI API.
	 *
	 * @param array      $fireworksConfig The Fireworks settings.
	 * @param Agent|null $agent           Agent configuration, for its model.
	 *
	 * @return OpenAIConfig The configuration, with the base URL ending in /v1.
	 *
	 * @throws Exception When the Fireworks API key is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function fireworksConfig(array $fireworksConfig, ?Agent $agent): OpenAIConfig {
		$config = new OpenAIConfig();
		if (empty($fireworksConfig['apiKey']) === true) {
			throw new Exception('Fireworks AI API key is not configured', 503);
		}

		$config->apiKey = $fireworksConfig['apiKey'];
		$config->model = $this->chatModel(
			agent: $agent,
			default: ($fireworksConfig['chatModel'] ?? 'accounts/fireworks/models/llama-v3p1-8b-instruct')
		);

		$config->url = FireworksBaseUrl::of(fireworksConfig: $fireworksConfig);
		return $config;
	}//end fireworksConfig()

	/**
	 * The agent's model when it has one, otherwise the configured model.
	 *
	 * @param Agent|null $agent   Agent configuration.
	 * @param mixed      $default The model from the provider settings.
	 *
	 * @return mixed The model to use.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function chatModel(?Agent $agent, mixed $default): mixed {
		$agentModel = $agent?->getModel();
		if (empty($agentModel) === false) {
			return $agentModel;
		}

		return $default;
	}//end chatModel()
}//end class
