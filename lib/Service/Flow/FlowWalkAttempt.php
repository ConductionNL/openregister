<?php

/**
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use Throwable;

/**
 * One walk of a run through the engine: its result written back, or the run failed when the engine throws.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowWalkAttempt {
	/**
	 * Constructor.
	 *
	 * @param FlowEngine     $engine  Walks the graph.
	 * @param FlowRunRecords $records Writes the result back, or fails the run.
	 */
	public function __construct(
		private readonly FlowEngine $engine,
		private readonly FlowRunRecords $records,
	) {
	}//end __construct()

	/**
	 * Walk a marked-running run and persist what it reached.
	 *
	 * An error inside the engine releases the walk's stream claims and fails the run;
	 * an error while writing the result back is not caught here.
	 *
	 * @param FlowRun             $run    The run, already marked running.
	 * @param FlowRunStart        $start  The engine's starting point, with its node context.
	 * @param FlowRunOrigin       $origin The seed items and start node.
	 * @param FlowStreamWalk|null $walk   The stream walk, when the service has stream persistence.
	 *
	 * @return FlowRun The persisted or failed run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function walk(FlowRun $run, FlowRunStart $start, FlowRunOrigin $origin, ?FlowStreamWalk $walk): FlowRun {
		try {
			$result = $this->engine->run(start: $start->withStreams(streams: $walk), origin: $origin);
		} catch (Throwable $e) {
			$failure = $this->records->failure();
			$failure->releaseWalk(walk: $walk);
			return $failure->failWalk(run: $run, error: $e);
		}

		return $this->records->resultWriter()->persist(run: $run, result: $result);
	}//end walk()
}//end class
