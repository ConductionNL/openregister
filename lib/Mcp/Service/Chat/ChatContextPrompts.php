<?php

/**
 * The context sections of a chat's system prompt.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

/**
 * Renders what the chat knows about where the user is and what was retrieved for them.
 *
 * Both sections are appended to the agent's own prompt; each is empty when there
 * is nothing to tell the model.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class ChatContextPrompts {

	/**
	 * Render the CnAiContext snapshot the widget sends with each message for the system prompt.
	 *
	 * Without it the LLM has no idea which app the user is in, and calls
	 * another app's tools. The snapshot is small and free-form (typically
	 * {app, slug, view, objectId}); it is rendered as a bullet list so the
	 * model can quote individual fields.
	 *
	 * @param array $cnAiContext The app context snapshot.
	 *
	 * @return string The prompt section, or an empty string without a snapshot.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function appContext(array $cnAiContext): string {
		if (empty($cnAiContext) === true) {
			return '';
		}

		$prompt = "\n\nCURRENT APP CONTEXT (this is where the user is RIGHT NOW — prefer tools that match this app):\n";
		foreach ($cnAiContext as $key => $value) {
			if (is_scalar($value) === true) {
				$prompt .= "- {$key}: " . (string)$value . "\n";
				continue;
			}

			$prompt .= "- {$key}: " . json_encode($value, JSON_UNESCAPED_SLASHES) . "\n";
		}

		return $prompt;
	}//end appContext()

	/**
	 * Render the retrieved RAG context for the system prompt.
	 *
	 * @param mixed $contextText The retrieved context text.
	 *
	 * @return string The prompt section, or an empty string without context.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function ragContext(mixed $contextText): string {
		if (empty($contextText) === true) {
			return '';
		}

		$prompt = "\n\nUse the following context to answer the user's question:\n\n";
		$prompt .= "CONTEXT:\n" . $contextText . "\n\n";
		$prompt .= "If the context doesn't contain relevant information, say so honestly. ";
		return $prompt . 'Always cite which sources you used when answering.';
	}//end ragContext()
}//end class
