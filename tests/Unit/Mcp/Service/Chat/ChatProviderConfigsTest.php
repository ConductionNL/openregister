<?php

/**
 * Chat provider configs test
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;
use OCA\OpenRegister\Mcp\Service\Chat\ChatProviderConfigs;
use PHPUnit\Framework\TestCase;

final class ChatProviderConfigsTest extends TestCase {
	public function testNoProviderOrAnUnknownOneFallsBackForTheTitle(): void {
		$configs = new ChatProviderConfigs();

		$this->assertNull($configs->titleConfig(chatProvider: null, llmConfig: []));
		$this->assertNull($configs->titleConfig(chatProvider: 'azure', llmConfig: []));
	}//end testNoProviderOrAnUnknownOneFallsBackForTheTitle()

	public function testAProviderWithoutItsCredentialFallsBackForTheTitle(): void {
		$configs = new ChatProviderConfigs();

		$this->assertNull($configs->titleConfig(chatProvider: 'ollama', llmConfig: []));
		$this->assertNull($configs->titleConfig(chatProvider: 'openai', llmConfig: ['openaiConfig' => ['apiKey' => '']]));
		$this->assertNull($configs->titleConfig(chatProvider: 'fireworks', llmConfig: []));
	}//end testAProviderWithoutItsCredentialFallsBackForTheTitle()

	public function testOllamaGetsItsApiUrlAndTheTitleTemperature(): void {
		$config = (new ChatProviderConfigs())->titleConfig(
			chatProvider: 'ollama',
			llmConfig: ['ollamaConfig' => ['url' => 'http://llm:11434/', 'chatModel' => 'mistral']]
		);

		$this->assertInstanceOf(OllamaConfig::class, $config);
		$this->assertSame('http://llm:11434/api/', $config->url);
		$this->assertSame('mistral', $config->model);
		$this->assertSame(0.7, $config->modelOptions['temperature']);
	}//end testOllamaGetsItsApiUrlAndTheTitleTemperature()

	public function testOpenAiAndFireworksBuildAnOpenAiConfig(): void {
		$configs = new ChatProviderConfigs();

		$openai = $configs->titleConfig(chatProvider: 'openai', llmConfig: ['openaiConfig' => ['apiKey' => 'sk-test']]);
		$fireworks = $configs->titleConfig(chatProvider: 'fireworks', llmConfig: ['fireworksConfig' => ['apiKey' => 'fw-test']]);

		$this->assertInstanceOf(OpenAIConfig::class, $openai);
		$this->assertSame('gpt-4o-mini', $openai->model);
		$this->assertInstanceOf(OpenAIConfig::class, $fireworks);
		$this->assertSame('accounts/fireworks/models/llama-v3p1-8b-instruct', $fireworks->model);
	}//end testOpenAiAndFireworksBuildAnOpenAiConfig()

	public function testASummaryForAnUnknownProviderGetsTheDefaultConfig(): void {
		$config = (new ChatProviderConfigs())->summaryConfig(chatProvider: 'azure', llmConfig: []);

		$this->assertInstanceOf(OpenAIConfig::class, $config);
	}//end testASummaryForAnUnknownProviderGetsTheDefaultConfig()

	public function testASummaryRefusesAKnownProviderWithoutItsCredential(): void {
		$configs = new ChatProviderConfigs();

		try {
			$configs->summaryConfig(chatProvider: 'openai', llmConfig: []);
			$this->fail('A missing API key must refuse the summary.');
		} catch (Exception $refusal) {
			$this->assertSame('OpenAI API key not configured', $refusal->getMessage());
			$this->assertSame(503, $refusal->getCode());
		}

		$this->expectExceptionMessage('Ollama URL not configured');
		$configs->summaryConfig(chatProvider: 'ollama', llmConfig: []);
	}//end testASummaryRefusesAKnownProviderWithoutItsCredential()
}//end class
