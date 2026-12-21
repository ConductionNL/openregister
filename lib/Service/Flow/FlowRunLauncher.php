<?php

/**
 * Queues a run of a flow and, for a synchronous caller, advances it inline.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;

/**
 * Starts one run of a flow as the acting user.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowRunLauncher {

	/**
	 * Constructor.
	 *
	 * @param FlowRunDispatch $dispatch The run queue and the inline advancer.
	 * @param string|null     $user     The acting user the run is queued for, or null.
	 */
	public function __construct(
		private readonly FlowRunDispatch $dispatch,
		private readonly ?string $user,
	) {
	}//end __construct()

	/**
	 * Queue a run, and advance it at once when the caller asked to wait.
	 *
	 * Queue FIRST, then advance the queued row — never execute instead of
	 * queueing. The run record is what the retry endpoint, the run log and
	 * every observability surface read; a synchronous run that skipped it
	 * would execute invisibly. `rethrow: true` because this call answers a
	 * request ABOUT this run: a caller who asked to wait has earned the error.
	 *
	 * @param Flow           $flow    The flow to run.
	 * @param FlowRunOptions $options Subject, context, trigger and whether to wait.
	 *
	 * @return FlowRun The queued run, or the advanced one for a synchronous caller.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function start(Flow $flow, FlowRunOptions $options): FlowRun {
		$run = $this->dispatch->runner->queueRun(
			flowId: (string)$flow->getUuid(),
			options: new FlowRunQueueOptions(
				subject: $options->subject,
				trigger: $options->trigger,
				context: $options->context,
				user: $this->user
			)
		);

		if ($options->sync === false) {
			return $run;
		}

		return $this->dispatch->advancer->advance(run: $run, rethrow: true);
	}//end start()
}//end class
