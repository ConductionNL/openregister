<?php

/**
 * OpenRegister chat error responses
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;

/**
 * The error responses of the chat API.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatErrorResponses {
	/**
	 * Hold the translator.
	 *
	 * @param IL10N $l10n The translator.
	 *
	 * @return void
	 */
	public function __construct(private readonly IL10N $l10n) {
	}//end __construct()

	/**
	 * An error body with an error label and a message.
	 *
	 * @param string $error   The error label
	 * @param string $message The message
	 *
	 * @return array{error: string, message: string} The response body
	 */
	public function body(string $error, string $message): array {
		return ['error' => $error, 'message' => $message];
	}//end body()

	/**
	 * The 404 response for a conversation that does not exist.
	 *
	 * @return JSONResponse The refusal
	 */
	public function conversationNotFound(): JSONResponse {
		return new JSONResponse(
			data: $this->body(error: $this->l10n->t('Conversation not found'), message: $this->l10n->t('The requested conversation does not exist')),
			statusCode: 404
		);
	}//end conversationNotFound()

	/**
	 * The 403 response for a conversation the current user does not own.
	 *
	 * @return JSONResponse The refusal
	 */
	public function accessDenied(): JSONResponse {
		return new JSONResponse(
			data: $this->body(error: $this->l10n->t('Access denied'), message: $this->l10n->t('You do not have access to this conversation')),
			statusCode: 403
		);
	}//end accessDenied()

	/**
	 * Build a feedback error response from a translated error and message.
	 *
	 * @param array{0: string, 1: string} $texts      The translated error and message.
	 * @param int                         $statusCode The HTTP status.
	 *
	 * @return JSONResponse
	 */
	public function feedback(array $texts, int $statusCode): JSONResponse {
		return new JSONResponse(data: $this->body(error: $texts[0], message: $texts[1]), statusCode: $statusCode);
	}//end feedback()

	/**
	 * The error label of a failed message send, by HTTP status.
	 *
	 * @param int $statusCode The HTTP status of the failure.
	 *
	 * @return string The translated label.
	 */
	public function sendMessageType(int $statusCode): string {
		return match ($statusCode) {
			400 => $this->l10n->t('Missing conversation or agentUuid'),
			403 => $this->l10n->t('Access denied'),
			404 => $this->l10n->t('Conversation not found'),
			503 => $this->l10n->t('AI service not configured'),
			default => $this->l10n->t('Failed to process message'),
		};
	}//end sendMessageType()
}//end class
