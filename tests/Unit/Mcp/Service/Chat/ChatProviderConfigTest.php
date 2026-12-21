<?php

/**
 * The LLPhant config a chat run is built on: the provider's URL, key and
 * model, the agent's model over the default, and the agent's temperature
 * as a model option.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use Exception;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Service\Chat\ChatProviderConfig;
use OCA\OpenRegister\Mcp\Service\Chat\FireworksBaseUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChatProviderConfig::class)]
#[UsesClass(FireworksBaseUrl::class)]
#[UsesClass(Agent::class)]
final class ChatProviderConfigTest extends TestCase {
	/**
	 * An agent with the given model and temperature.
	 *
	 * @param string|null $model       The agent's model.
	 * @param float|null  $temperature The agent's temperature.
	 *
	 * @return Agent
	 */
	private function agent(?string $model, ?float $temperature): Agent {
		$agent = new Agent();
		$agent->setModel($model);
		$agent->setTemperature($temperature);

		return $agent;
	}//end agent()

	public function testOllamaGetsItsApiPathAndTheDefaultModelWithoutAnAgent(): void {
		$config = (new ChatProviderConfig())->build(
			llmConfig: ['chatProvider' => 'ollama', 'ollamaConfig' => ['url' => 'http://ollama:11434/']],
			agent: null
		);

		$this->assertInstanceOf(expected: OllamaConfig::class, actual: $config);
		$this->assertSame(expected: 'http://ollama:11434/api/', actual: $config->url);
		$this->assertSame(expected: 'llama2', actual: $config->model);
		$this->assertArrayNotHasKey(key: 'temperature', array: $config->modelOptions);
	}//end testOllamaGetsItsApiPathAndTheDefaultModelWithoutAnAgent()

	public function testTheAgentsModelAndTemperatureWinOverTheConfiguredModel(): void {
		$config = (new ChatProviderConfig())->build(
			llmConfig: ['chatProvider' => 'openai', 'openaiConfig' => ['apiKey' => 'k', 'chatModel' => 'gpt-4o']],
			agent: $this->agent(model: 'gpt-4.1', temperature: 0.2)
		);

		$this->assertInstanceOf(expected: OpenAIConfig::class, actual: $config);
		$this->assertSame(expected: 'k', actual: $config->apiKey);
		$this->assertSame(expected: 'gpt-4.1', actual: $config->model);
		$this->assertSame(expected: 0.2, actual: $config->modelOptions['temperature']);
	}//end testTheAgentsModelAndTemperatureWinOverTheConfiguredModel()

	public function testAnAgentWithoutAModelKeepsTheConfiguredModel(): void {
		$config = (new ChatProviderConfig())->build(
			llmConfig: ['chatProvider' => 'openai', 'openaiConfig' => ['apiKey' => 'k', 'chatModel' => 'gpt-4o']],
			agent: $this->agent(model: '', temperature: null)
		);

		$this->assertSame(expected: 'gpt-4o', actual: $config->model);
		$this->assertArrayNotHasKey(key: 'temperature', array: $config->modelOptions);
	}//end testAnAgentWithoutAModelKeepsTheConfiguredModel()

	public function testFireworksIsAnOpenAiConfigOnItsOwnV1BaseUrl(): void {
		$config = (new ChatProviderConfig())->build(
			llmConfig: ['chatProvider' => 'fireworks', 'fireworksConfig' => ['apiKey' => 'fw', 'baseUrl' => 'https://fw.example/inference/']],
			agent: null
		);

		$this->assertInstanceOf(expected: OpenAIConfig::class, actual: $config);
		$this->assertSame(expected: 'fw', actual: $config->apiKey);
		$this->assertSame(expected: 'https://fw.example/inference/v1', actual: $config->url);
		$this->assertSame(expected: 'accounts/fireworks/models/llama-v3p1-8b-instruct', actual: $config->model);
	}//end testFireworksIsAnOpenAiConfigOnItsOwnV1BaseUrl()

	public function testAMissingOllamaUrlIsRefused(): void {
		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Ollama URL is not configured');

		(new ChatProviderConfig())->build(llmConfig: ['chatProvider' => 'ollama'], agent: null);
	}//end testAMissingOllamaUrlIsRefused()

	public function testAMissingApiKeyIsAServiceUnavailable(): void {
		foreach (['openai' => 'OpenAI', 'fireworks' => 'Fireworks AI'] as $provider => $label) {
			try {
				(new ChatProviderConfig())->build(llmConfig: ['chatProvider' => $provider], agent: null);
				$this->fail(message: $provider . ' without a key was accepted');
			} catch (Exception $e) {
				$this->assertSame(expected: $label . ' API key is not configured', actual: $e->getMessage());
				$this->assertSame(expected: 503, actual: $e->getCode());
			}
		}
	}//end testAMissingApiKeyIsAServiceUnavailable()

	public function testAnUnknownProviderIsRefused(): void {
		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Unsupported chat provider: mistral');

		(new ChatProviderConfig())->build(llmConfig: ['chatProvider' => 'mistral'], agent: null);
	}//end testAnUnknownProviderIsRefused()
}//end class
