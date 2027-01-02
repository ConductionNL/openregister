<?php

/**
 * Which tasks an inbox read keeps, by their own fields.
 *
 * Part of one inbox read's {@see TaskInboxCriteria}.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * Restrictions on state, terminality, priority and kind.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxFilter {

	/**
	 * Constructor.
	 *
	 * @param TaskInboxStates    $state      Restrict on state and terminality.
	 * @param string|null        $priority   Restrict to one priority.
	 * @param string|null        $kind       When set, only tasks carrying this kind.
	 * @param string|null        $term       When set, only tasks whose title or description holds every word of it.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function __construct(
		public readonly TaskInboxStates $state = new TaskInboxStates(),
		public readonly ?string $priority = null,
		public readonly ?string $kind = null,
		public readonly ?string $term = null,
	) {
	}//end __construct()
}//end class
