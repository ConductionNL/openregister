<?php

/**
 * OpenRegister task inbox query
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Db\TaskInboxStates;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\IRequest;

/**
 * The inbox query for the caller: the request's filters plus the caller's groups and admin fact.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */
final class TaskInboxQuery {

	/**
	 * The one overdue derivation's clock.
	 *
	 * @var ?TaskTemporalProjection
	 */
	private readonly ?TaskTemporalProjection $temporal;

	/**
	 * The caller's audience: uid, groups and admin fact.
	 *
	 * @var TaskInboxCaller
	 */
	private readonly TaskInboxCaller $caller;

	/**
	 * Take the request and the services the query reads.
	 *
	 * @param IRequest                $request  The request.
	 * @param TasksControllerServices $services The tasks controller services.
	 */
	public function __construct(
		private readonly IRequest $request,
		TasksControllerServices $services,
	) {
		$this->temporal = $services->domain->temporal;
		$this->caller = new TaskInboxCaller(services: $services);
	}//end __construct()

	/**
	 * The inbox query for the caller, from the requested scope, states, overdue cutoff and sort.
	 *
	 * @param string                                                                     $uid   The caller.
	 * @param array{limit: int, offset: int, scope: string, states: array<int, string>} $asked The page window, scope and states.
	 *
	 * @return TaskInboxCriteria The criteria.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function criteria(string $uid, array $asked): TaskInboxCriteria {
		$sort = (string)($this->request->getParam('sort') ?? TaskInboxCriteria::SORT_DUE);

		return new TaskInboxCriteria(
			audience: $this->caller->audience(uid: $uid, scope: $asked['scope']),
			selection: new TaskInboxSelection(
				filter: new TaskInboxFilter(state: new TaskInboxStates(states: $asked['states'], isTerminal: $this->requestedTerminal())),
				window: new TaskInboxDueWindow(overdueAt: $this->overdueAt()),
				order: new TaskInboxOrder(sort: ltrim($sort, '-'), sortDescending: str_starts_with($sort, '-'))
			),
		);
	}//end criteria()

	/**
	 * The overdue cutoff when the request asks for overdue tasks only.
	 *
	 * @return \DateTime|null The cutoff, or null for no overdue filter.
	 */
	private function overdueAt(): mixed {
		$overdue = $this->request->getParam('overdue');
		if ($overdue !== null && filter_var($overdue, FILTER_VALIDATE_BOOLEAN) === true) {
			return ($this->temporal ?? new TaskTemporalProjection())->now();
		}

		return null;
	}//end overdueAt()

	/**
	 * The terminality filter, when the request names one.
	 *
	 * @return bool|null True/false to restrict; null for both
	 */
	private function requestedTerminal(): ?bool {
		$raw = $this->request->getParam('isTerminal');
		if ($raw === null) {
			return null;
		}

		return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
	}//end requestedTerminal()

}//end class
