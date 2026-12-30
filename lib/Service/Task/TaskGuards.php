<?php

/**
 * The optional guards of the task lifecycle verbs, as one bundle.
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
 * The guards {@see TaskService} consults besides its authorization service.
 *
 * Each one is optional, so hand-built test services can leave it out; what an
 * absent guard means is documented per property and is unchanged from when
 * they were separate constructor arguments of TaskService.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final class TaskGuards
{
	/**
	 * Refuses a self-decision on a sequence position BEFORE the performer check,
	 * so the reason is honest. Null: no sequence policy is enforced.
	 *
	 * @var TaskSequenceDecisionGuard|null
	 */
	public readonly ?TaskSequenceDecisionGuard $sequenceGuard;

	/**
	 * Refuses a CREATE whose subject object the caller may not read. Null: a
	 * guard without an object service is used, which refuses every named subject.
	 *
	 * @var TaskSubjectAccessGuard|null
	 */
	public readonly ?TaskSubjectAccessGuard $subjects;

	/**
	 * Refuses a delegation to someone without the task's mandate. Null: a guard
	 * without collaborators is used, which refuses every delegation that has
	 * something to check.
	 *
	 * @var TaskMandateGuard|null
	 */
	public readonly ?TaskMandateGuard $mandates;

	/**
	 * Routes a task assigned to an absent person to their stand-in. Null: nobody
	 * is substituted.
	 *
	 * @var TaskSubstitution|null
	 */
	public readonly ?TaskSubstitution $substitution;

	/**
	 * Constructor.
	 *
	 * @param TaskDecisionGuards|null $decisions The sequence and mandate guards. Absent, neither is set.
	 * @param TaskIntakeGuards|null   $intake    The subject access guard and the substitution. Absent, neither is set.
	 */
	public function __construct(?TaskDecisionGuards $decisions=null, ?TaskIntakeGuards $intake=null)
	{
		$this->sequenceGuard = $decisions?->sequenceGuard;
		$this->mandates      = $decisions?->mandates;
		$this->subjects      = $intake?->subjects;
		$this->substitution  = $intake?->substitution;

	}//end __construct()
}//end class
