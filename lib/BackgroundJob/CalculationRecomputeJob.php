<?php

/**
 * OpenRegister calculation recompute job
 *
 * A recompute over more objects than the endpoint handles in the request runs
 * here, as a recorded run the operations console lists. Its counts land on the
 * run row's details when it ends.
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
 * @spec openspec/changes/recompute-and-reindex-on-demand/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\JobRunProgressInterface;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeSelection;

/**
 * Recomputes a queued selection's calculated fields and writes the counts onto its run row.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class CalculationRecomputeJob extends RecordedQueuedJob {

	/**
	 * Constructor.
	 *
	 * @param RecordedJobRuntime        $runtime        The scheduler clock and the recorder that writes the run row.
	 * @param CalculationRematerialiser $rematerialiser Re-evaluates and saves the rows.
	 * @param SchemaCatalogInterface    $catalog        Finds the register and schema by id.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		RecordedJobRuntime $runtime,
		private readonly CalculationRematerialiser $rematerialiser,
		private readonly SchemaCatalogInterface $catalog,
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
	 * @spec openspec/changes/recompute-and-reindex-on-demand/specs/computed-fields/spec.md
	 */
	protected function runRecorded(mixed $argument): void {
		if (is_array($argument) === false || isset($argument['register'], $argument['schema']) === false) {
			throw new InvalidArgumentException('A recompute run names its register and schema.');
		}

		$register = $this->catalog->registers()->find($argument['register'], _multitenancy: false);
		$schema   = $this->catalog->schemas()->find($argument['schema'], _multitenancy: false);
		$result   = $this->rematerialiser->run(
			table: new RegisterSchema(register: $register, schema: $schema),
			selection: RecomputeSelection::fromArgument(argument: $argument),
			dryRun: (($argument['dryRun'] ?? false) === true)
		);

		if ($this->recorder instanceof JobRunProgressInterface) {
			$this->recorder->progress(jobClass: static::class, details: $result->toArray());
		}
	}//end runRecorded()
}//end class
