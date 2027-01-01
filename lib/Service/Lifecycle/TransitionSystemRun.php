<?php

/**
 * OpenRegister TransitionSystemRun
 *
 * Runs a transition as the system on behalf of an app, and logs that
 * OpenRegister's own checks were skipped for it.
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

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The system path of a transition. Moved out of TransitionEngine unchanged.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionSystemRun {

	/**
	 * Constructor.
	 *
	 * @param LifecycleWriteBoundary $writeBoundary Runs the write as the system for the approved app and object.
	 * @param LoggerInterface        $logger        Records that the checks were skipped.
	 * @param IUserSession           $userSession   The caller named in the log.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleWriteBoundary $writeBoundary,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession
	) {
	}//end __construct()

	/**
	 * Apply a transition as the system on behalf of an app, logged.
	 *
	 * OpenRegister's own read and update checks are skipped; the transition's guard still runs.
	 *
	 * @param TransitionRun $run   The transition, its subject resolved as the system.
	 * @param string        $app   The app the transition runs on behalf of.
	 * @param Closure       $write The move itself: fn(): ObjectEntity.
	 *
	 * @return ObjectEntity The transitioned object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function run(TransitionRun $run, string $app, Closure $write): ObjectEntity {
		$this->logger->info(
			'[TransitionEngine] Transition run as the system on behalf of an app; '
			. 'OpenRegister\'s own read and update checks were skipped, the transition\'s guard still runs.',
			$this->context(run: $run, app: $app)
		);

		return $this->writeBoundary->runningAsSystem(
			approval: new SystemApproval(app: $app, uuid: (string)$run->request->object->getUuid()),
			write: $write
		);
	}//end run()

	/**
	 * The log context of a transition run as the system on behalf of an app.
	 *
	 * @param TransitionRun $run The transition.
	 * @param string        $app The app the transition runs on behalf of.
	 *
	 * @return array<string, mixed>
	 */
	private function context(TransitionRun $run, string $app): array {
		return [
			'app' => 'openregister',
			'onBehalfOfApp' => $app,
			'caller' => $this->userSession->getUser()?->getUID(),
			'uuid' => (string)$run->request->object->getUuid(),
			'action' => $run->request->action,
		];
	}//end context()
}//end class
