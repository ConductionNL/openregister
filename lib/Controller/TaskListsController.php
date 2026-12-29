<?php

/**
 * TaskListsController
 *
 * The task lists a person's task can go into, for the task dialog's list picker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\TaskListsServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Lists the VTODO calendars of a user that the session user may write to.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TaskListsController extends Controller {

	/**
	 * The object task store.
	 *
	 * @var ObjectCalendarTasksInterface
	 */
	private readonly ObjectCalendarTasksInterface $tasks;

	/**
	 * Finds or makes the session user's task list.
	 *
	 * @var VtodoCalendarLocator|null
	 */
	private readonly ?VtodoCalendarLocator $locator;

	/**
	 * The session user.
	 *
	 * @var IUserSession|null
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * Names a new list in the user's language.
	 *
	 * @var IL10N|null
	 */
	private readonly ?IL10N $l10n;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request  The HTTP request.
	 * @param TaskListsServices $services The controller's services.
	 */
	public function __construct(IRequest $request, TaskListsServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->tasks       = $services->tasks;
		$this->locator     = $services->locator;
		$this->userSession = $services->userSession;
		$this->l10n        = $services->l10n;
	}//end __construct()

	/**
	 * The task lists of a user that the session user may write to.
	 *
	 * `user` (default: the session user) names whose lists; the answer only
	 * ever holds the session user's own lists or lists that user shared with
	 * the session user with write access.
	 *
	 * @return JSONResponse `[{id, uri, displayName, color, owner, shared}]`, or 401 without a session user.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Read from the session user's own calendar home (CalDavBackend::getCalendarsForUser of the
	 *   IUserSession UID); `user` only filters those calendars by owner and cannot widen the read.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function index(): JSONResponse {
		try {
			$lists = $this->tasks->writableTaskLists(owner: (string)($this->request->getParam('user') ?? ''));
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(data: $lists);
	}//end index()

	/**
	 * Give the session user a task list when they have none (#977).
	 *
	 * Without a calendar that takes tasks, no task can be created on an
	 * object; the Tasks tab offers this as its empty state. Idempotent: a
	 * user who already has a task list gets that one back with 200.
	 *
	 * @return JSONResponse `{id, uri, created}`: 201 when made now, 200 when it existed; 401 without a session user.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Writes only the session user's own calendar home (IUserSession UID); no parameter names a user.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
	 */
	public function create(): JSONResponse {
		$uid = $this->userSession?->getUser()?->getUID();
		if ($this->locator === null || $uid === null || $uid === '') {
			return new JSONResponse(data: ['error' => 'No session'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$list = $this->locator->ensureForUser(uid: $uid, name: $this->listName());
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $list, statusCode: self::statusFor(list: $list));
	}//end create()

	/**
	 * 201 for a list made now, 200 for one that existed.
	 *
	 * @param array<string, mixed> $list The list `ensureForUser()` answered.
	 *
	 * @return int
	 */
	private static function statusFor(array $list): int {
		if ($list['created'] === true) {
			return Http::STATUS_CREATED;
		}

		return Http::STATUS_OK;
	}//end statusFor()

	/**
	 * The name the request gives the list, else the translated default.
	 *
	 * @return string
	 */
	private function listName(): string {
		$name = trim((string)($this->request->getParam('name') ?? ''));
		if ($name !== '') {
			return $name;
		}

		return $this->l10n?->t('Tasks') ?? 'Tasks';
	}//end listName()
}//end class
