<?php
/**
 * FlowRunSeedInterface: writing a seeded flow run and asking whether a run is parked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Seeded flow runs, for an area above Processes that ships example or seed data.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
interface FlowRunSeedInterface {

	/**
	 * A run parked on a step: a timer, a child run or a webhook. The value of `FlowRun::STATUS_SUSPENDED`, which a
	 * test pins to it, so a seeded run reads its status through this port and never names the entity.
	 *
	 * @var string
	 */
	public const STATUS_SUSPENDED = 'suspended';

	/**
	 * Statuses from which a run will never advance on its own: the values of `FlowRun::TERMINAL`, which a test pins
	 * to it, in the same order.
	 *
	 * @var array<int, string>
	 */
	public const TERMINAL = ['completed', 'stopped', 'dead_letter', 'failed'];

	/**
	 * Store a finished run, or one parked on a step.
	 *
	 * The run: `flow` (the flow uuid), `flowVersion` (int|null), `status`, `subject`,
	 * optional `subjectRegister`, `subjectSchema`, `trigger` (default the flow's, else
	 * `manual`), `triggeredBy`, `error`, `created`, `updated`, and `node` for a
	 * suspended run (the step it waits on). The run takes the flow's organisation.
	 *
	 * @param array<string, mixed> $run The run.
	 *
	 * @return string The new run's uuid.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such flow.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function seed(array $run): string;

	/**
	 * Whether the run with this uuid exists and waits on a step.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function isParked(string $runUuid): bool;
}//end interface
