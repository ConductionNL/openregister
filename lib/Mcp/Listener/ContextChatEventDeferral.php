<?php

/**
 * ContextChatEventDeferral — moves Context Chat work for an object to a
 * ContextChatSubmissionJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-
 * eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;

/**
 * Enqueues an object's uuid and schema id for the ContextChatSubmissionJob
 * when deferral is on. Split out of ContextChatSubmissionListener.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatEventDeferral {

	/**
	 * Wire the deferral.
	 *
	 * @param ListenerDeferralInterface|null $deferral The deferral contract; null runs every event inline.
	 */
	public function __construct(
		private readonly ?ListenerDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Whether events are deferred to a job rather than handled inline.
	 *
	 * @return bool True when a deferral is wired and enabled.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-post-event-object-listeners-must-defer-heavy-work-through-the-existing-deferral-contract
	 */
	public function enabled(): bool {
		return $this->deferral !== null && $this->deferral->isDeferralEnabled() === true;
	}//end enabled()

	/**
	 * Enqueue an object for the ContextChatSubmissionJob, coalesced on its uuid.
	 *
	 * The job reads the object as it is then, submits it when it still exists
	 * and removes its content when it is gone, so a create and an update in one
	 * request become one job entry.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param string $schemaId The object's schema id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-post-event-object-listeners-must-defer-heavy-work-through-the-existing-deferral-contract
	 */
	public function defer(string $uuid, string $schemaId): void {
		$this->deferral?->deferEntry(
			deferred: new DeferredEntry(
				jobClass: IntegrationsJobHandlesInterface::CONTEXT_CHAT_SUBMISSION,
				entry: ['uuid' => $uuid, 'schemaId' => $schemaId]
			),
			options: new DeferralOptions(dedupeKey: $uuid)
		);
	}//end defer()
}//end class
