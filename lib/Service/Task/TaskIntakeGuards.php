<?php

/**
 * The task guards that a created or assigned task passes through.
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
 * The subject access guard and the substitution of {@see TaskGuards}.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final readonly class TaskIntakeGuards
{
	/**
	 * Constructor.
	 *
	 * @param TaskSubjectAccessGuard|null $subjects     Refuses a CREATE whose subject object the caller may
	 *                                                  not read. Absent, a guard without an object service is used.
	 * @param TaskSubstitution|null       $substitution Routes a task assigned to an absent person to their
	 *                                                  stand-in. Absent, nobody is substituted.
	 */
	public function __construct(
		public ?TaskSubjectAccessGuard $subjects=null,
		public ?TaskSubstitution $substitution=null,
	) {

	}//end __construct()
}//end class
