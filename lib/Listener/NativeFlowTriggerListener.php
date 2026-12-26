<?php

/**
 * Fires non-object Nextcloud events into the flow engine.
 *
 * {@see FlowTriggerListener} handles OpenRegister object lifecycle events, whose
 * subject is an object with a register and schema. This handles the other kind
 * of native trigger — a file written, a user created — whose subject is not an
 * OpenRegister object at all. There is nothing to resolve as a subject, so the
 * event's details ride on the run as a `payload` instead, and the worker seeds
 * the run's first item from it ({@see FlowRunWorker}). A flow reads a file's
 * path or a user's id exactly as it would an object's fields.
 *
 * These flows match on the trigger id alone (their register/schema are left
 * empty — a file has neither), so a flow wired to `file.created` runs whenever a
 * file appears, wherever it appears.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\Flow\FlowTriggerServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\AbstractNodeEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\Node;
use OCP\IUserSession;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAssignedEvent;
use OCP\SystemTag\TagUnassignedEvent;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserDeletedEvent;
use Throwable;

/**
 * Queues flow runs on native file and user events.
 *
 * @template-implements IEventListener<NodeCreatedEvent|NodeWrittenEvent|NodeDeletedEvent|UserCreatedEvent|UserDeletedEvent|ShareCreatedEvent|ShareDeletedEvent|TagAssignedEvent|TagUnassignedEvent>
 */
class NativeFlowTriggerListener implements IEventListener {

	/**
	 * Turns a native event into its trigger id and payload.
	 *
	 * @var NativeFlowEventDescriber
	 */
	private readonly NativeFlowEventDescriber $describer;

	/**
	 * Constructor.
	 *
	 * @param FlowTriggerServiceInterface $triggers Queues the runs.
	 * @param IUserSession $userSession The acting user, for attribution.
	 * @param ISystemTagManager $tagManager Names the tags of a tag event.
	 */
	public function __construct(
		private readonly FlowTriggerServiceInterface $triggers,
		private readonly IUserSession $userSession,
		ISystemTagManager $tagManager,
	) {
		$this->describer = new NativeFlowEventDescriber(tagManager: $tagManager);
	}//end __construct()

	/**
	 * Translate a native event into a trigger, with its details as the payload.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-native-triggers/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		[$eventId, $payload] = $this->describer->describe(event: $event);
		if ($eventId === null) {
			return;
		}

		$this->triggers->fire(
			event: $eventId,
			subject: [],
			user: $this->userSession->getUser()?->getUID(),
			context: ['payload' => $payload]
		);
	}//end handle()
}//end class
