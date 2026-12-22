<?php

/**
 * OpenRegister chat conversation guard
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

use OCA\OpenRegister\Kernel\Contracts\ConversationMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;

/**
 * Refuses a request about a conversation that is missing or not the caller's.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatConversationGuard {
	/**
	 * Hold the collaborators.
	 *
	 * @param ConversationMapperInterface $conversationMapper The conversation mapper.
	 * @param ChatErrorResponses          $errors             The error responses.
	 * @param IL10N                       $l10n               The translator.
	 * @param string                      $userId             The acting user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConversationMapperInterface $conversationMapper,
		private readonly ChatErrorResponses $errors,
		private readonly IL10N $l10n,
		private readonly string $userId
	) {
	}//end __construct()

	/**
	 * The refusal for a conversation id the caller may not use, or null when it is theirs.
	 *
	 * @param int $conversationId The conversation id.
	 *
	 * @return JSONResponse|null The refusal, or null when the conversation is the caller's.
	 */
	public function refusal(int $conversationId): ?JSONResponse {
		if (empty($conversationId) === true) {
			return new JSONResponse(
				data: $this->errors->body(error: $this->l10n->t('Missing conversationId'), message: $this->l10n->t('conversationId is required')),
				statusCode: 400
			);
		}

		try {
			$owner = $this->conversationMapper->find($conversationId)->getUserId();
		} catch (DoesNotExistException) {
			return $this->errors->conversationNotFound();
		}

		if ($owner !== $this->userId) {
			return $this->errors->accessDenied();
		}

		return null;
	}//end refusal()
}//end class
