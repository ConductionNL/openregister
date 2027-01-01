<?php

/**
 * OpenRegister LifecycleMoveAnnounceListener
 *
 * Announces a move a plain save made along a declared transition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * After a plain save moved an object along a declared transition, dispatch
 * `ObjectTransitionedEvent` for it.
 *
 * Only `TransitionEngine` used to dispatch the event, so the same committed
 * move was announced through `transition()` and silent through a `PUT`. A
 * move the engine names is skipped here (its save runs inside
 * `LifecycleWriteBoundary::declaringAction()`), so it fires exactly once.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleMoveAnnounceListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LifecycleEditReader $edits     Reads the declared transition the save moved along.
	 * @param TransitionAnnouncer $announcer Dispatches the event the way the engine does.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleEditReader $edits,
		private readonly TransitionAnnouncer $announcer,
	) {
	}//end __construct()

	/**
	 * Announce the move the saved object made, when it made one.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$saved = $event->getNewObject();
		$move = $this->edits->committedMoveOf(saved: $saved, stored: $event->getOldObject());
		if ($move !== null) {
			$this->announcer->announce(object: $saved, move: $move);
		}
	}//end handle()
}//end class
