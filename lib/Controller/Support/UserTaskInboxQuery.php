<?php

/**
 * The user-wide task inbox query as the request asks for it.
 *
 * Reads the page window, the lifecycle states, the terminality and overdue
 * filters and the sort key from the request, and builds the inbox criteria
 * for an audience the controller resolves. Split out of TasksController,
 * which keeps the session, group and admin lookups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskState;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\IRequest;

/**
 * Request parsing and criteria building for GET /api/tasks.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */
final class UserTaskInboxQuery {

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The current request.
	 * @param TaskTemporalProjection|null $temporal Clock for the overdue cutoff; the default projection when null.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?TaskTemporalProjection $temporal,
	) {
	}//end __construct()

	/**
	 * What the request asks for: the page window, the scope and the lifecycle states.
	 *
	 * @return array{limit: int, offset: int, scope: string, states: array<int, string>} The ask.
	 *
	 * @throws TaskValidationException When a state value is in no known vocabulary
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
	 */
	public function asked(): array {
		$window = $this->pageWindow();
		$scope = (string)($this->request->getParam('scope') ?? TaskInboxCriteria::SCOPE_ALL);

		return $window + ['scope' => $scope, 'states' => $this->requestedStates()];
	}//end asked()

	/**
	 * The requested page window: limit capped at 200, offset.
	 *
	 * @return array{limit: int, offset: int} The window.
	 */
	private function pageWindow(): array {
		$limit = min((int)($this->request->getParam('_limit') ?? $this->request->getParam('limit') ?? 50), 200);
		$offset = (int)($this->request->getParam('_offset') ?? $this->request->getParam('offset') ?? 0);

		return ['limit' => $limit, 'offset' => $offset];
	}//end pageWindow()

	/**
	 * The lifecycle states the request filters on, through the published mapping.
	 *
	 * @return array<int, string> Canonical CMMN states; empty means no state filter
	 *
	 * @throws TaskValidationException When a value is in no known vocabulary
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
	 */
	private function requestedStates(): array {
		$raw = ($this->request->getParam('state') ?? $this->request->getParam('status'));
		if (is_string($raw) === false || trim($raw) === '') {
			return [];
		}

		$states = [];
		foreach (array_filter(array_map('trim', explode(',', $raw))) as $value) {
			$states[] = TaskState::normalise(value: $value)['state'];
		}

		return array_values(array_unique($states));
	}//end requestedStates()

	/**
	 * The requested filter and sort: the scope and states already read, the overdue cutoff and the sort key.
	 *
	 * @param array<string, mixed> $asked The scope and states the caller read from the request.
	 *
	 * @psalm-param array{scope: string, states: array<int, string>} $asked
	 *
	 * @return array{scope: string, states: array<int, string>, overdueAt: ?DateTime, sort: string} The filter.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
	 */
	public function filter(array $asked): array {
		return [
			'scope' => $asked['scope'],
			'states' => $asked['states'],
			'overdueAt' => $this->overdueAt(),
			'sort' => (string)($this->request->getParam('sort') ?? TaskInboxCriteria::SORT_DUE),
		];
	}//end filter()

	/**
	 * The inbox query for the caller's audience (uid, groups, admin fact, scope).
	 *
	 * The filter carries the requested scope and states, the overdue cutoff
	 * (null when not filtered) and the sort key (`-` prefixed for descending).
	 *
	 * @param TaskInboxAudience    $audience Who asks, and over which scope.
	 * @param array<string, mixed> $filter   The requested filter and sort.
	 *
	 * @psalm-param array{scope: string, states: array<int, string>, overdueAt: ?DateTime, sort: string} $filter
	 *
	 * @return TaskInboxCriteria The criteria.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
	 */
	public function criteria(TaskInboxAudience $audience, array $filter): TaskInboxCriteria {
		$sort = $filter['sort'];

		return new TaskInboxCriteria(
			audience: $audience,
			selection: new TaskInboxSelection(
				filter: new TaskInboxFilter(states: $filter['states'], isTerminal: $this->requestedTerminal()),
				window: new TaskInboxDueWindow(overdueAt: $filter['overdueAt']),
				order: new TaskInboxOrder(sort: ltrim($sort, '-'), sortDescending: str_starts_with($sort, '-'))
			),
		);
	}//end criteria()

	/**
	 * The overdue cutoff when the request asks for overdue tasks only.
	 *
	 * @return DateTime|null The cutoff, or null for no overdue filter.
	 */
	private function overdueAt(): ?DateTime {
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
