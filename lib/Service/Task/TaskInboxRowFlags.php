<?php

/**
 * What answers the derived flags of an inbox row: blocked, can and the assignee's absence.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\TaskBlockerMapperInterface;

/**
 * What answers the derived flags of an inbox row, for {@see TaskInboxService}. An absent source
 * leaves its flag neutral: no row is blocked, the `can` list is empty, no absence fields.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
 */
final class TaskInboxRowFlags {
	/**
	 * Bundle the sources.
	 *
	 * @param TaskBlockerMapperInterface|null $blockers     Answers which blockers are still open, for `blocked`.
	 * @param TaskVerbList|null               $verbs        The per-row `can` list.
	 * @param TaskSubstitution|null           $substitution Says whether a user assignee is away and until when.
	 */
	public function __construct(
		public readonly ?TaskBlockerMapperInterface $blockers = null,
		public readonly ?TaskVerbList $verbs = null,
		public readonly ?TaskSubstitution $substitution = null,
	) {
	}//end __construct()
}//end class
