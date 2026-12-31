<?php

/**
 * LlmChatProbe: read what an LLPhant chat instance keeps to itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Mcp\Service\Chat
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

use LLPhant\Chat\OllamaChat;
use LLPhant\Chat\OpenAIChat;
use ReflectionClass;

/**
 * The usage of a chat's last call and whether it has tools registered.
 * Split from ResponseGenerationHandler, which runs the chat.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class LlmChatProbe
{

	/**
	 * The usage of the last call: the token counts an Ollama chat reports, and the LLM time.
	 *
	 * @param mixed $chat    The chat that answered.
	 * @param float $llmTime The seconds the LLM took.
	 *
	 * @return array<string, mixed> The usage; `llmSeconds` is always set.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function usageOf(mixed $chat, float $llmTime): array {
		$usage = [];
		if ($chat instanceof OllamaChat) {
			// `lastUsage` comes from patches/llphant-ollama-usage-capture.patch; an
			// LLPhant without that patch has no such property, so read it only when set.
			$fields = get_object_vars($chat);
			$usage  = (array)($fields['lastUsage'] ?? []);
		}

		$usage['llmSeconds'] = round($llmTime, 2);

		return $usage;
	}//end usageOf()

	/**
	 * Whether any tools are registered on the chat.
	 *
	 * The `tools` property is protected on both OpenAIChat and OllamaChat; it
	 * is read via reflection to avoid forking LLPhant just to add a public getter.
	 *
	 * @param OpenAIChat|OllamaChat $chat Configured chat instance.
	 *
	 * @return bool True when the instance has at least one FunctionInfo registered.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function hasTools(OpenAIChat|OllamaChat $chat): bool {
		try {
			$refl = new ReflectionClass($chat);
			if ($refl->hasProperty(name: 'tools') === false) {
				return false;
			}

			$tools = $refl->getProperty(name: 'tools')->getValue($chat);
			return is_array($tools) === true && $tools !== [];
		} catch (\Throwable) {
			return false;
		}
	}//end hasTools()
}//end class
