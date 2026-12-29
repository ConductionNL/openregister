<?php

/**
 * The task guards that decide who may decide or delegate a task.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * The sequence guard and the mandate guard of {@see TaskGuards}.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final readonly class TaskDecisionGuards
{
	/**
	 * Constructor.
	 *
	 * @param TaskSequenceDecisionGuard|null $sequenceGuard Refuses a self-decision on a sequence position
	 *                                                      BEFORE the performer check. Absent, no sequence
	 *                                                      policy is enforced.
	 * @param TaskMandateGuard|null          $mandates      Refuses a delegation to someone without the task's
	 *                                                      mandate. Absent, a guard without collaborators is used.
	 */
	public function __construct(
		public ?TaskSequenceDecisionGuard $sequenceGuard=null,
		public ?TaskMandateGuard $mandates=null,
	) {

	}//end __construct()
}//end class
