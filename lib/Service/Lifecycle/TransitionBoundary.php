<?php

/**
 * OpenRegister TransitionBoundary
 *
 * Opens the automatic-transition boundary around a named transition, as its actor or as the system.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;

/**
 * Wraps a named transition in the automatic-transition boundary, as the actor or as the system.
 *
 * The boundary goes around the whole transition, not around its save: the transition's own
 * `ObjectTransitionedEvent` is dispatched after the save returns, and a listener must see the named move
 * before any automatic move that followed from it. Leaving the OUTERMOST boundary drains, so the entity
 * answered is the one the last automatic move produced, when there was one.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionBoundary {

	/**
	 * Runs the whole move as another user.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Names the transition for the listeners and wraps the automatic-transition pass.
	 *
	 * @var LifecycleWriteBoundary
	 */
	private readonly LifecycleWriteBoundary $writeBoundary;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineServices $services The object service and the write boundary.
	 * @param TransitionApplier        $applier  Applies the transition inside the boundary.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		TransitionEngineServices $services,
		private readonly TransitionApplier $applier
	) {
		$this->objectService = $services->subjects->objectService;
		$this->writeBoundary = $services->dispatch->writeBoundary;
	}//end __construct()

	/**
	 * Apply the transition inside the boundary, as the actor when one is given.
	 *
	 * @param string               $objectId Object id/uuid/slug.
	 * @param string               $action   The transition action name.
	 * @param array<string, mixed> $data     The input values for the transition's declared `inputs`.
	 * @param IUser|null           $actor    The user the whole move runs as (automatic moves after it included,
	 *                                       records-bulk-transition D-1); null for the session user.
	 *
	 * @return ObjectEntity The saved object after the transition and any automatic moves.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function asActor(string $objectId, string $action, array $data, ?IUser $actor): ObjectEntity {
		$command = new TransitionCommand(objectId: $objectId, submission: new TransitionSubmission(action: $action, data: $data));
		$move = fn (): ObjectEntity => $this->writeBoundary->around(
			write: fn (): ObjectEntity => $this->applier->apply(command: $command)
		);
		if ($actor === null) {
			return $move();
		}

		return $this->objectService->runAs($actor, $move);
	}//end asActor()

	/**
	 * Apply the transition inside the boundary as the system, for the app that approved the caller.
	 *
	 * @param string               $objectId Object id/uuid/slug.
	 * @param string               $action   The transition action name.
	 * @param array<string, mixed> $data     The input values for the transition's declared `inputs`.
	 * @param string               $app      The id of the app taking responsibility for the caller check.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws InvalidArgumentException When `$app` is empty.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function asSystem(string $objectId, string $action, array $data, string $app): ObjectEntity {
		$command = new TransitionCommand(objectId: $objectId, submission: new TransitionSubmission(action: $action, data: $data));
		$app = trim($app);
		if ($app === '') {
			throw new InvalidArgumentException('A transition run as the system must name the app that approved the caller.');
		}

		return $this->writeBoundary->around(
			write: fn (): ObjectEntity => $this->applier->apply(command: $command, asSystemFor: $app)
		);
	}//end asSystem()
}//end class
