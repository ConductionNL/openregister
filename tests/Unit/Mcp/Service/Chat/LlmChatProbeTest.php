<?php

/**
 * Unit tests for LlmChatProbe: the usage of a chat's last call and whether it has tools.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use LLPhant\Chat\FunctionInfo\FunctionInfo;
use LLPhant\Chat\OllamaChat;
use LLPhant\OllamaConfig;
use OCA\OpenRegister\Mcp\Service\Chat\LlmChatProbe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * An Ollama chat's usage is copied with the LLM time; other chats get the LLM time alone.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\LlmChatProbe::class)]
final class LlmChatProbeTest extends TestCase {

	/**
	 * A real Ollama chat; building it opens no connection.
	 *
	 * @return OllamaChat
	 */
	private static function ollama(): OllamaChat {
		$config        = new OllamaConfig();
		$config->model = 'llama-test';

		return new OllamaChat(config: $config);
	}//end ollama()

	/**
	 * The usage an Ollama chat carries is kept, with the LLM time rounded to two decimals.
	 *
	 * @return void
	 */
	public function testAnOllamaChatsUsageIsKeptWithTheLlmTime(): void {
		$chat = self::ollama();
		if (property_exists($chat, 'lastUsage') === false) {
			$this->markTestSkipped(message: 'LLPhant is installed without the usage-capture patch.');
		}

		$chat->lastUsage = ['promptTokens' => 11, 'completionTokens' => 7, 'totalDurationMs' => 5];

		$usage = (new LlmChatProbe())->usageOf(chat: $chat, llmTime: 1.23456);

		$this->assertSame(expected: ['promptTokens' => 11, 'completionTokens' => 7, 'totalDurationMs' => 5, 'llmSeconds' => 1.23], actual: $usage);
	}//end testAnOllamaChatsUsageIsKeptWithTheLlmTime()

	/**
	 * An Ollama chat without its usage (an LLPhant without the usage-capture
	 * patch, here an unset property) gets the LLM time alone, without an error.
	 *
	 * @return void
	 */
	public function testAnOllamaChatWithoutItsUsageGetsTheLlmTimeAlone(): void {
		$chat = self::ollama();
		if (property_exists($chat, 'lastUsage') === true) {
			unset($chat->lastUsage);
		}

		$this->assertSame(expected: ['llmSeconds' => 0.75], actual: (new LlmChatProbe())->usageOf(chat: $chat, llmTime: 0.75));
	}//end testAnOllamaChatWithoutItsUsageGetsTheLlmTimeAlone()

	/**
	 * A chat that reports no usage gets the LLM time alone.
	 *
	 * @return void
	 */
	public function testAnotherChatGetsTheLlmTimeAlone(): void {
		$this->assertSame(expected: ['llmSeconds' => 0.5], actual: (new LlmChatProbe())->usageOf(chat: new stdClass(), llmTime: 0.5));
		$this->assertSame(expected: ['llmSeconds' => 2.0], actual: (new LlmChatProbe())->usageOf(chat: null, llmTime: 2.0));
	}//end testAnotherChatGetsTheLlmTimeAlone()

	/**
	 * A chat has tools once a FunctionInfo is registered on it.
	 *
	 * @return void
	 */
	public function testAChatHasToolsOnceOneIsRegistered(): void {
		$chat  = self::ollama();
		$probe = new LlmChatProbe();

		$this->assertFalse(condition: $probe->hasTools(chat: $chat));

		$chat->addTool(new FunctionInfo('lookup', new stdClass(), 'Looks something up.', []));

		$this->assertTrue(condition: $probe->hasTools(chat: $chat));
	}//end testAChatHasToolsOnceOneIsRegistered()
}//end class
