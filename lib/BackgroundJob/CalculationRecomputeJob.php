<?php

/**
 * OpenRegister calculation recompute job
 *
 * A recompute over more objects than the endpoint handles in the request, or
 * over the children of a parent with more than 200 of them, runs here as a
 * recorded run the operations console lists. Its counts land on the run row.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\JobRunProgressInterface;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeInterface;

/**
 * Recomputes a queued selection's calculated fields and writes the counts onto its run row.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class CalculationRecomputeJob extends RecordedQueuedJob {

	/**
	 * Constructor.
	 *
	 * @param RecordedJobRuntime            $runtime   The scheduler clock and the recorder that writes the run row.
	 * @param CalculationRecomputeInterface $recompute Re-evaluates and saves the rows.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		RecordedJobRuntime $runtime,
		private readonly CalculationRecomputeInterface $recompute,
	) {
		parent::__construct(time: $runtime->time, recorder: $runtime->recorder);
	}//end __construct()

	/**
	 * Run the queued selection as its actor (the system when none) and record the counts.
	 *
	 * @param mixed $argument `{register, schema, ids|filters, actor, dryRun}`, as the endpoint or the
	 *                        referenced-calculation refresher (no actor: a parent's change) queued it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the argument names no register or schema.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	protected function runRecorded(mixed $argument): void {
		if (is_array($argument) === false || isset($argument['register'], $argument['schema']) === false) {
			throw new InvalidArgumentException('A recompute run names its register and schema.');
		}

		$counts = $this->recompute->recomputeQueued(argument: $argument);
		if ($this->recorder instanceof JobRunProgressInterface) {
			$this->recorder->progress(jobClass: static::class, details: $counts);
		}
	}//end runRecorded()
}//end class
