<?php

/**
 * OpenRegister TaskInboxCriteriaBuilder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;

/**
 * Builds the inbox criteria of a caller's query.
 *
 * One builder for the inbox page and for the counts, so a count is the
 * inbox's `total` for the same query by construction.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxCriteriaBuilder {

	/**
	 * Constructor.
	 *
	 * @param TaskTemporalProjection $temporal The one derivation class of the overdue clock instant.
	 */
	public function __construct(
		private readonly TaskTemporalProjection $temporal,
	) {
	}//end __construct()

	/**
	 * The inbox criteria of a caller's query, or why there are none.
	 *
	 * @param TaskInboxAudience $audience Who asks: the session user, their groups, admin or not, and the scope.
	 * @param ListQuery         $query    The page, filters and sort.
	 *
	 * @return TaskInboxCriteria|string The criteria, or the message for an unparseable due instant.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function build(TaskInboxAudience $audience, ListQuery $query): TaskInboxCriteria|string {
		// The derived-overdue filter takes its clock instant from the one
		// derivation class, so filter and projection cannot disagree.
		$overdueAt = $this->overdueAt(overdue: $query->filters['overdue']);
		$window    = TaskInboxQueryReader::dueWindow(dueAfter: $query->filters['dueAfter'], dueBefore: $query->filters['dueBefore']);
		if ($window['error'] !== null) {
			return (string) $window['error'];
		}

		$due = new TaskInboxDueWindow(overdueAt: $overdueAt, dueAfter: $window['after'], dueBefore: $window['before']);

		return new TaskInboxCriteria(audience: $audience, selection: TaskInboxQueryReader::selection(query: $query, due: $due));
	}//end build()

	/**
	 * The clock instant of the derived-overdue filter, when `overdue` is true.
	 *
	 * @param string|null $overdue The parameter.
	 *
	 * @return DateTime|null The instant, or null for no overdue filter.
	 */
	private function overdueAt(?string $overdue): ?DateTime {
		if (TaskInboxQueryReader::isTrue(value: $overdue) === false) {
			return null;
		}

		return $this->temporal->now();
	}//end overdueAt()
}//end class
