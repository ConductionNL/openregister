<?php

/**
 * Queues CalculationRecomputeJob, once per argument while it is pending.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The job list behind the recompute queue: ten quick edits of one parent make one run.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class CalculationRecomputeQueue implements CalculationRecomputeQueueInterface {

	/**
	 * Constructor.
	 *
	 * @param IJobList $jobList The background job list.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly IJobList $jobList,
	) {
	}//end __construct()

	/**
	 * Queue the recompute unless the same argument is already waiting.
	 *
	 * @param array<string, mixed> $argument `{register, schema, ids|filters, actor, dryRun}`.
	 *
	 * @return bool True when it was added now, false when the same run was already pending.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function queue(array $argument): bool {
		if ($this->jobList->has(CalculationRecomputeJob::class, $argument) === true) {
			return false;
		}

		$this->jobList->add(CalculationRecomputeJob::class, $argument);
		return true;
	}//end queue()
}//end class
