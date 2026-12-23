<?php

/**
 * OpenRegister task inbox answers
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
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCA\OpenRegister\Service\Task\TaskStateRules;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * The user-wide task aggregate: reads the request, asks the engine inbox, shapes the page.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskStateRules is the stateless published status mapping.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */
final class TaskInboxAnswers {

	/**
	 * The engine inbox the aggregate answers from.
	 *
	 * @var ?TaskInboxServiceInterface
	 */
	private readonly ?TaskInboxServiceInterface $inbox;

	/**
	 * Names the caller for the aggregate.
	 *
	 * @var ?IUserSession
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * Builds the inbox query from the request and the caller.
	 *
	 * @var TaskInboxQuery
	 */
	private readonly TaskInboxQuery $query;

	/**
	 * Take the request and the services the aggregate reads.
	 *
	 * @param IRequest                $request  The request.
	 * @param TasksControllerServices $services The tasks controller services.
	 */
	public function __construct(
		private readonly IRequest $request,
		TasksControllerServices $services,
	) {
		$this->inbox = $services->domain->inbox;
		$this->userSession = $services->platform->userSession;
		$this->query = new TaskInboxQuery(request: $request, services: $services);
	}//end __construct()

	/**
	 * Answer the aggregate page for the session user.
	 *
	 * @return JSONResponse The page; 401 without a session, 400 for an unmapped state, 500 on failure.
	 */
	public function page(): JSONResponse {
		$uid = $this->sessionUid();
		if ($uid === null) {
			return new JSONResponse(data: ['error' => 'No session'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$window = $this->pageWindow();
		$scope = (string)($this->request->getParam('scope') ?? TaskInboxCriteria::SCOPE_ALL);

		try {
			$states = $this->requestedStates();
		} catch (TaskValidationException $refused) {
			return new JSONResponse(data: ['error' => $refused->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->inboxPage(uid: $uid, asked: $window + ['scope' => $scope, 'states' => $states]);
	}//end page()

	/**
	 * The session user's uid when the aggregate can answer, else null.
	 *
	 * Null without an inbox, a session user or a non-blank uid: each is
	 * answered with the same 401 before any parameter is read.
	 *
	 * @return string|null The uid.
	 */
	private function sessionUid(): ?string {
		$uid = $this->userSession?->getUser()?->getUID();
		if ($this->inbox === null || $uid === null || trim($uid) === '') {
			return null;
		}

		return $uid;
	}//end sessionUid()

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
	 * Answer one inbox page for the caller.
	 *
	 * @param string                                                                     $uid   The caller.
	 * @param array{limit: int, offset: int, scope: string, states: array<int, string>} $asked The page window, scope and states.
	 *
	 * @return JSONResponse The page, or 500 with the failure's message.
	 */
	private function inboxPage(string $uid, array $asked): JSONResponse {
		try {
			$criteria = $this->query->criteria(uid: $uid, asked: $asked);

			return new JSONResponse(
				data: $this->inbox->inbox(criteria: $criteria, page: new TaskInboxPage(limit: $asked['limit'], offset: $asked['offset']))
			);
		} catch (Throwable $failure) {
			return new JSONResponse(
				data: ['error' => $failure->getMessage()],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}
	}//end inboxPage()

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
			$states[] = TaskStateRules::normalise(value: $value)['state'];
		}

		return array_values(array_unique($states));
	}//end requestedStates()

}//end class
