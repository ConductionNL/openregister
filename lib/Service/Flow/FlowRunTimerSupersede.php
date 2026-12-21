<?php

/**
 * The timer side of applying a run migration: supersede the open timers whose node moved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Supersede a migrated run's open timers whose node the mapping moved (D-4).
 *
 * Split from FlowRunMigrationService, which still decides WHEN this runs:
 * after the run is written, never before.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowRunTimerSupersede {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMigrationTimers $timers Open timers of a run, and their supersession.
	 * @param LoggerInterface        $logger The logger.
	 */
	public function __construct(
		private readonly FlowRunMigrationTimers $timers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Supersede the open timers whose node moved under the mapping (D-4).
	 *
	 * 🔑 ONLY THE ONES WHOSE NODE CHANGED. A timer on a node the target kept
	 * under the same id is measuring the same wait against the same deadline,
	 * and re-arming it would restart a clock the applicant is already counting.
	 * Elapsed time is kept either way: `supersede()` re-arms from the anchoring
	 * event, not from now.
	 *
	 * @param FlowRunMigration $migration The run, node mapping and actor.
	 *
	 * @return int How many were superseded.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function supersedeTimers(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === []) {
			return 0;
		}

		$moved = 0;
		foreach ($this->timers->timers->findOpenByRun(runUuid: $migration->runUuid) as $timer) {
			if ($this->nodeMoved(timer: $timer, mapping: $mapping) === true && $this->supersede(timer: $timer, migration: $migration) === true) {
				$moved++;
			}
		}

		return $moved;
	}//end supersedeTimers()

	/**
	 * Whether a timer's node is one the mapping moves.
	 *
	 * @param FlowTimer             $timer   The open timer.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return boolean True when the timer's node is mapped.
	 */
	private function nodeMoved(FlowTimer $timer, array $mapping): bool {
		$nodeId = trim((string)$timer->getNodeId());

		return $nodeId !== '' && array_key_exists($nodeId, $mapping) === true;
	}//end nodeMoved()

	/**
	 * Supersede one timer, logging rather than failing when it cannot be.
	 *
	 * NOT fatal to the migration, and said out loud. The run has already
	 * moved; refusing here would leave it on the target version with the
	 * caller told it failed, which is the one state nobody can act on.
	 *
	 * @param FlowTimer        $timer     The open timer.
	 * @param FlowRunMigration $migration The run and actor.
	 *
	 * @return boolean True when superseded.
	 */
	private function supersede(FlowTimer $timer, FlowRunMigration $migration): bool {
		$uuid = (string)$timer->getUuid();
		try {
			$this->timers->timerService->supersede(
				move: new TimerAnchorMove(uuid: $uuid, anchorEventAt: new DateTime()),
				change: new TimerChange(reason: FlowRunMigrationService::LOG_ENTRY, actor: $migration->actor)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowRunMigrationService] run ' . $migration->runUuid . ' migrated, but timer '
					. $uuid . ' could not be superseded: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return false;
		}

		return true;
	}//end supersede()
}//end class
