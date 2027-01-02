<?php

/**
 * The state restriction of an inbox read: which states, and terminal or not. Part of a {@see TaskInboxFilter}.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Restrictions on a task's state and on its terminality.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxStates {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $states     Restrict to these states.
	 * @param bool|null          $isTerminal Restrict on terminality, or null for both.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function __construct(
		public readonly array $states = [],
		public readonly ?bool $isTerminal = null,
	) {
	}//end __construct()
}//end class
