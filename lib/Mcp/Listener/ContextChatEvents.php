<?php

/**
 * The object lifecycle events the Context Chat listener reacts to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCP\EventDispatcher\Event;

/**
 * Reads the object of a create, update or delete event, and defers the work to a job.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatEvents {
	/**
	 * Constructor.
	 *
	 * @param ListenerDeferralInterface|null $deferral Moves the work to a ContextChatSubmissionJob; null runs it inline.
	 */
	public function __construct(
		private readonly ?ListenerDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Whether the work is deferred to a background job.
	 *
	 * @return bool True when deferral is available and enabled.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function defers(): bool {
		return ($this->deferral !== null && $this->deferral->isDeferralEnabled() === true);
	}//end defers()

	/**
	 * Whether the event deletes its object.
	 *
	 * @param Event $event The lifecycle event.
	 *
	 * @return bool True for an ObjectDeletedEvent.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function isDeletion(Event $event): bool {
		return $event instanceof ObjectDeletedEvent;
	}//end isDeletion()

	/**
	 * Defer the submission of one object, deduplicated on its uuid.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param string $schemaId The object's schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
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

	/**
	 * The object a lifecycle event is about: the new state for an update.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return ObjectEntity|null The object, or null for an event that is no object lifecycle event.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function objectOf(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectDeletedEvent) {
			return $event->getObject();
		}

		return null;
	}//end objectOf()
}//end class
