<?php

/**
 * OpenRegister TransitionAnnouncer
 *
 * Dispatches ObjectTransitionedEvent for a committed move, without letting a
 * listener undo it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches ObjectTransitionedEvent for a committed move.
 *
 * One place for the engine and for a plain save that moved the object along a
 * declared transition, so both announce a move the same way: the same scope,
 * the same actor and the same rule that a listener which throws is logged and
 * never undoes the committed write.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionAnnouncer {


	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher        $eventDispatcher Dispatches the event.
	 * @param IUserSession            $userSession     Names the acting user.
	 * @param LifecycleWriteBoundary  $writeBoundary   Says which automatic transition is being applied.
	 * @param TransitionEventScope    $scope           The register and schema to advertise.
	 * @param LoggerInterface         $logger          Logs a listener that throws.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly IUserSession $userSession,
		private readonly LifecycleWriteBoundary $writeBoundary,
		private readonly TransitionEventScope $scope,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dispatch `ObjectTransitionedEvent` without letting a listener undo the write.
	 *
	 * `ObjectTransitionedEvent` is a POST event: by the time it is dispatched the
	 * lifecycle mutation has been saved. A listener's exception would report
	 * failure for work that succeeded (and a retry would then be refused as "not
	 * allowed from the current state"), so it is logged at ERROR with the
	 * exception attached and not rethrown. The pre-event (`*ing`) family is not
	 * touched: a veto belongs there.
	 *
	 * The acting user is read from the session. `automatic` is read from the
	 * pass's ambient frame, never from a parameter: a caller that could pass it
	 * could claim a move a person asked for was made by a rule.
	 *
	 * @param ObjectEntity   $object The saved object, in its post-transition state.
	 * @param TransitionMove $move   The action applied and the states it moved between.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function announce(ObjectEntity $object, TransitionMove $move): void {
		$event = $this->transitionedEvent(object: $object, move: $move);

		try {
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->reportListenerFailure(event: $event, error: $e);
		}
	}//end announce()

	/**
	 * The event of a committed move: its scope, and the actor read from the session and the pass's ambient frame.
	 *
	 * @param ObjectEntity   $object The saved object, in its post-transition state.
	 * @param TransitionMove $move   The action applied and the states it moved between.
	 *
	 * @return ObjectTransitionedEvent The event to dispatch.
	 */
	private function transitionedEvent(ObjectEntity $object, TransitionMove $move): ObjectTransitionedEvent {
		$applying = $this->writeBoundary->applyingAction();

		return new ObjectTransitionedEvent(
			object: $object,
			move: $move,
			scope: $this->scope->of(object: $object),
			actor: new TransitionActor(
				userId: $this->userSession->getUser()?->getUID(),
				automatic: ($applying !== null && $applying === $move->action)
			)
		);
	}//end transitionedEvent()

	/**
	 * Log a listener that threw on a committed move at ERROR, with the exception attached; never rethrow.
	 *
	 * @param ObjectTransitionedEvent $event The event the listener threw on.
	 * @param Throwable               $error What it threw.
	 *
	 * @return void
	 */
	private function reportListenerFailure(ObjectTransitionedEvent $event, Throwable $error): void {
		$this->logger->error(
			'[TransitionEngine] A listener threw on ObjectTransitionedEvent. '
			. 'The transition itself is COMMITTED; the listener\'s side effect did not run.',
			self::failureContext(event: $event, error: $error)
		);
	}//end reportListenerFailure()

	/**
	 * The log context of a listener failure: the object, its scope, the move and the exception.
	 *
	 * @param ObjectTransitionedEvent $event The event the listener threw on.
	 * @param Throwable               $error What it threw.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function failureContext(ObjectTransitionedEvent $event, Throwable $error): array {
		return [
			'app' => 'openregister',
			'uuid' => $event->getObject()->getUuid(),
			'register' => $event->getRegister(),
			'schema' => $event->getSchema(),
			'action' => $event->getAction(),
			'from' => $event->getFrom(),
			'to' => $event->getTo(),
			'exception' => $error,
		];
	}//end failureContext()
}//end class
