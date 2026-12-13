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
	 * Constructor.
	 *
	 * @param TaskSequenceDecisionGuard|null $sequenceGuard Refuses a self-decision on a sequence position
	 *                                                      BEFORE the performer check, so the reason is
	 *                                                      honest. Absent, no sequence policy is enforced.
	 * @param TaskSubjectAccessGuard|null    $subjects      Refuses a CREATE whose subject object the caller
	 *                                                      may not read. Absent, a guard without an object
	 *                                                      service is used, which refuses every named subject.
	 * @param TaskMandateGuard|null          $mandates      Refuses a delegation to someone without the task's
	 *                                                      mandate. Absent, a guard without collaborators is
	 *                                                      used, which refuses every delegation that has
	 *                                                      something to check.
	 * @param TaskSubstitution|null          $substitution  Routes a task assigned to an absent person to their
	 *                                                      stand-in. Absent, nobody is substituted.
	 */
	public function __construct(
		public readonly ?TaskSequenceDecisionGuard $sequenceGuard=null,
		public readonly ?TaskSubjectAccessGuard $subjects=null,
		public readonly ?TaskMandateGuard $mandates=null,
		public readonly ?TaskSubstitution $substitution=null,
	) {

	}//end __construct()
}//end class
