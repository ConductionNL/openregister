<?php

/**
 * Applies the `transition:` outcome of an expired lifecycle timer to its object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the named transition of an expired lifecycle timer on the system path.
 *
 * The engine is looked up when a timer fires, not injected, because the
 * transition engine reaches the flow nodes, which reach the timer service.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleTimerOutcome {

	/**
	 * The app id the system path names as the one that took the decision.
	 */
	public const APP = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the transition engine when a timer fires.
	 * @param LoggerInterface    $logger    Diagnostics.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this applies to the timer: an object subject with a `transition:` outcome.
	 *
	 * @param FlowTimer $timer The fired timer.
	 *
	 * @return bool True when the timer moves an object.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public function appliesTo(FlowTimer $timer): bool {
		return $timer->getSubjectType() === 'object' && $this->action(timer: $timer) !== null;
	}//end appliesTo()

	/**
	 * Run the timer's transition on its object as the system.
	 *
	 * A refusal (a guard that does not hold, an object that left the
	 * transition's source states) is logged and leaves the object where it is;
	 * the timer is not retried.
	 *
	 * @param FlowTimer $timer The fired timer.
	 *
	 * @return bool True when the object moved.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public function apply(FlowTimer $timer): bool {
		$action = $this->action(timer: $timer);
		if ($timer->getSubjectType() !== 'object' || $action === null) {
			return false;
		}

		try {
			$this->engine()->transitionAsSystem(objectId: (string)$timer->getSubjectUuid(), action: $action, app: self::APP);
		} catch (Throwable $e) {
			$this->logRefusal(timer: $timer, error: $e);
			return false;
		}

		return true;
	}//end apply()

	/**
	 * Log that the engine refused the timer's transition; the object stays where it is.
	 *
	 * @param FlowTimer $timer The fired timer.
	 * @param Throwable $error The refusal.
	 *
	 * @return void
	 */
	private function logRefusal(FlowTimer $timer, Throwable $error): void {
		$this->logger->warning(
			'[LifecycleTimerOutcome] Timer {timer} did not move object {object} through {action}: {reason}',
			[
				'timer' => (string)$timer->getUuid(),
				'object' => (string)$timer->getSubjectUuid(),
				'action' => (string)$this->action(timer: $timer),
				'reason' => $error->getMessage(),
			]
		);
	}//end logRefusal()

	/**
	 * The transition name of a `transition:<name>` outcome the lifecycle reconciler armed, or null for any other timer.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return string|null The transition name.
	 */
	private function action(FlowTimer $timer): ?string {
		$outcome = (string)($timer->getOnExpiry() ?? '');
		if (str_starts_with($outcome, 'transition:') === false) {
			return null;
		}

		$action = trim(substr($outcome, strlen('transition:')));
		if ($action === '') {
			return null;
		}

		// Only a timer the lifecycle reconciler armed names its transition in the metadata. Any other
		// timer with a transition outcome on an object (a wettelijk one armed by a flow, say) must not
		// move the object on the system path, which skips the caller's own rights.
		$armedFor = (($timer->getMetadata() ?? [])[LifecycleScheduleReconciler::METADATA_TRANSITION] ?? null);
		if ($armedFor !== $action) {
			return null;
		}

		return $action;
	}//end action()

	/**
	 * The transition engine.
	 *
	 * @return TransitionEngine The engine.
	 */
	private function engine(): TransitionEngine {
		return $this->container->get(TransitionEngine::class);
	}//end engine()
}//end class
