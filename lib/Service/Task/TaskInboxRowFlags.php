<?php

/**
 * The services behind an inbox row's derived flags.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\TaskBlockerMapperInterface;

/**
 * The services behind an inbox row's derived flags: blocked, the per-row `can` list and
 * the assignee's absence. Every service is optional: absent, its flag reads empty.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxRowFlags {

	/**
	 * Constructor.
	 *
	 * @param ?TaskBlockerMapperInterface $blockers     Answers which blockers are still open, for the derived
	 *                                                  `blocked` flag. Absent, no row is blocked.
	 * @param ?TaskVerbList               $verbs        The per-row `can` list; without it a row read for someone carries
	 *                                                  an empty one.
	 * @param ?TaskSubstitution           $substitution Says whether a user assignee is away and until when; absent,
	 *                                                  rows carry no absence fields.
	 */
	public function __construct(
		public readonly ?TaskBlockerMapperInterface $blockers = null,
		public readonly ?TaskVerbList $verbs = null,
		public readonly ?TaskSubstitution $substitution = null,
	) {
	}//end __construct()
}//end class
