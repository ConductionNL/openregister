<?php

/**
 * Plan items on the shared clock: arm, cancel, and act on an expiry.
 *
 * Listens for {@see CaseItemTransitionedEvent} (dispatched after the
 * transition commits): an item entering `active` arms its timers, an item
 * reaching a terminal state cancels them. Listens for
 * {@see FlowTimerFiredEvent}: an enforcing expiry on a plan item terminates
 * it. Nothing under Service\Flow depends on Service\Case; this listener is
 * the coupling, and it points one way.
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
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Event\CaseItemTransitionedEvent;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Service\Case\CasePlanItemTimersInterface;
use OCA\OpenRegister\Service\Case\CasePlanServiceInterface;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Wires plan items to the timer core.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
class CaseItemTimerListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param CasePlanItemTimersInterface $timers What a deadline means for an item.
	 * @param CasePlanServiceInterface $plans The one transition path.
	 */
	public function __construct(
		private readonly CasePlanItemTimersInterface $timers,
		private readonly CasePlanServiceInterface $plans,
	) {

	}//end __construct()

	/**
	 * Handle a plan-item transition or a fired timer.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof CaseItemTransitionedEvent) {
			$this->onTransitioned(event: $event);

			return;
		}

		if ($event instanceof FlowTimerFiredEvent) {
			$this->onTimerFired(event: $event);
		}
	}//end handle()

	/**
	 * Arm an item's deadlines on entering active; disarm them on going terminal.
	 *
	 * @param CaseItemTransitionedEvent $event The transition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function onTransitioned(CaseItemTransitionedEvent $event): void {
		// The event carries the Kernel read contract; only the plan engine's own
		// CaseItem row is ever dispatched, and the timers arm on that row.
		$item = $event->getItem();
		if ($item instanceof CaseItem === false) {
			return;
		}

		if ($item->getState() === CaseItem::STATE_ACTIVE) {
			$this->timers->onEntered(item: $item, act: new FlowTimerAct(actor: null, now: new DateTimeImmutable()));
		}

		if ($item->isInTerminalState() === true) {
			$this->timers->onTerminal(item: $item);
		}
	}//end onTransitioned()

	/**
	 * Expire the plan item a fired timer names, if it names one.
	 *
	 * @param FlowTimerFiredEvent $event The fired timer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function onTimerFired(FlowTimerFiredEvent $event): void {
		$itemUuid = $this->timers->itemToTerminate(event: $event);
		if ($itemUuid !== null) {
			$this->plans->onTimerExpired(itemUuid: $itemUuid, timerUuid: (string)$event->getTimer()->getUuid());
		}
	}//end onTimerFired()
}//end class
