<?php

/**
 * OpenRegister chat support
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

/**
 * The helpers of the chat controller, built from its services bundle.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatSupport {
	/**
	 * The error responses.
	 *
	 * @var ChatErrorResponses
	 */
	public readonly ChatErrorResponses $errors;

	/**
	 * The conversation ownership guard.
	 *
	 * @var ChatConversationGuard
	 */
	public readonly ChatConversationGuard $guard;

	/**
	 * The feedback writer.
	 *
	 * @var ChatFeedbackWriter
	 */
	public readonly ChatFeedbackWriter $feedback;

	/**
	 * The organisation-scoped usage counts.
	 *
	 * @var ChatOrganisationStats
	 */
	public readonly ChatOrganisationStats $stats;

	/**
	 * Build the helpers.
	 *
	 * @param ChatControllerServices $services The services of the chat controller.
	 * @param string                 $userId   The acting user.
	 *
	 * @return void
	 */
	public function __construct(ChatControllerServices $services, string $userId) {
		$l10n         = $services->platform->l10n;
		$this->errors = new ChatErrorResponses(l10n: $l10n);
		$this->guard  = new ChatConversationGuard(
			conversationMapper: $services->mappers->conversationMapper,
			errors: $this->errors,
			l10n: $l10n,
			userId: $userId
		);
		$this->feedback = new ChatFeedbackWriter(
			feedbackMapper: $services->mappers->feedbackMapper,
			logger: $services->platform->logger,
			userId: $userId
		);
		$this->stats    = new ChatOrganisationStats(db: $services->platform->db);
	}//end __construct()
}//end class
