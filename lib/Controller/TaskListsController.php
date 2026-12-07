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
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Lists the VTODO calendars of a user that the session user may write to.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TaskListsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request The request.
	 * @param ObjectCalendarTasksInterface $tasks   The object task store.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectCalendarTasksInterface $tasks,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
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
}//end class
