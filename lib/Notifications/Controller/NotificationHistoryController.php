<?php

/**
 * REST controller for the notification history audit trail.
 *
 * Closes the `notificatie-engine` spec's
 * "Notification history MUST be stored and queryable for audit
 * purposes" requirement together with the
 * `Version1Date20260501100000` migration + the `NotificationHistory`
 * entity + the `NotificationHistoryMapper` query API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller;

use DateTime;
use OCA\OpenRegister\Notifications\Controller\Support\NotificationHistoryControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotificationHistoryRequest;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Class NotificationHistoryController.
 *
 * @psalm-suppress UnusedClass
 */
class NotificationHistoryController extends Controller {

	/**
	 * Reads the history query and the string parameters of the request.
	 *
	 * @var NotificationHistoryRequest
	 */
	private readonly NotificationHistoryRequest $history;

	/**
	 * Active session, drives the per-caller filter scope (F07).
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The one writer of read, snooze and archive.
	 *
	 * @var NotificationClearingService
	 */
	private readonly NotificationClearingService $clearing;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param NotificationHistoryControllerServices $services The controller's services.
	 */
	public function __construct(
		IRequest $request,
		NotificationHistoryControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->userSession = $services->userSession;
		$this->clearing = $services->clearing;
		$this->history = new NotificationHistoryRequest(services: $services, request: $request);
	}//end __construct()

	/**
	 * List notification history rows with optional filters.
	 *
	 * Supported query string params: `ruleId`, `channel`, `recipient`,
	 * `objectUuid`, `schemaId`, `registerId`, `status`, `subjectType`,
	 * `subjectId`, `eventId`, `unreadOnly`, `includeArchived`,
	 * `includeSnoozed`, `limit`, `offset`.
	 *
	 * An archived notice is absent unless asked for, and a notice snoozed into
	 * the future is absent until that moment: both leave the list without being
	 * read, which is exactly what distinguishes them from reading.
	 *
	 * @return JSONResponse JSON response with results, total, limit, offset.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(
				data: ['error' => 'Authentication required'],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return new JSONResponse(data: $this->history->page(uid: $user->getUID()));
	}//end index()

	/**
	 * Snooze one of the caller's own notices until a moment.
	 *
	 * A snooze postpones a notice, it never reads it: the notice is absent from
	 * the unread list until that moment and unread afterwards.
	 *
	 * @param int $id The notice's id.
	 *
	 * @return JSONResponse The notice as it now stands, or an error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	#[NoAdminRequired]
	public function snooze(int $id): JSONResponse {
		$moment = $this->snoozeMoment();
		if ($moment instanceof JSONResponse) {
			return $moment;
		}

		try {
			$row = $this->clearing->snooze(id: $id, until: $moment);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($row->jsonSerialize());
	}//end snooze()

	/**
	 * The `snoozedUntil` moment, or the 400 response refusing it.
	 *
	 * @return DateTime|JSONResponse
	 */
	private function snoozeMoment(): DateTime|JSONResponse {
		$until = $this->stringParam(name: 'snoozedUntil');
		if ($until === null) {
			return $this->badRequest(message: 'snoozedUntil is required', error: 'snoozed-until-required');
		}

		try {
			return new DateTime($until);
		} catch (\Throwable $e) {
			return $this->badRequest(message: 'snoozedUntil is not a moment', error: 'snoozed-until-invalid');
		}
	}//end snoozeMoment()

	/**
	 * Archive one of the caller's own notices, without reading it.
	 *
	 * The read state is left exactly as it was, so a notice archived unread
	 * still says so. That is the whole difference from marking it read.
	 *
	 * @param int $id The notice's id.
	 *
	 * @return JSONResponse The notice as it now stands, or an error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	#[NoAdminRequired]
	public function archive(int $id): JSONResponse {
		try {
			$row = $this->clearing->archive(id: $id);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($row->jsonSerialize());
	}//end archive()

	/**
	 * Mark a whole thread read: every notice the caller holds about one subject.
	 *
	 * The same write as opening the work, reached from the bell instead, so the
	 * two can never leave different state.
	 *
	 * @return JSONResponse How many notices were cleared, or an error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	#[NoAdminRequired]
	public function markThreadRead(): JSONResponse {
		$objectUuid = $this->stringParam(name: 'objectUuid');
		if ($objectUuid === null) {
			return $this->badRequest(message: 'objectUuid is required', error: 'object-uuid-required');
		}

		try {
			$cleared = $this->clearing->markThreadRead(objectUuid: $objectUuid, subjectId: $this->stringParam(name: 'subjectId'));
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(['cleared' => $cleared]);
	}//end markThreadRead()

	/**
	 * A 400 response with a message and an error code.
	 *
	 * @param string $message The message.
	 * @param string $error   The error code.
	 *
	 * @return JSONResponse
	 */
	private function badRequest(string $message, string $error): JSONResponse {
		return new JSONResponse(['message' => $message, 'error' => $error], Http::STATUS_BAD_REQUEST);
	}//end badRequest()

	/**
	 * A request parameter that is a non-empty string, null otherwise.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null
	 */
	private function stringParam(string $name): ?string {
		return ($this->history->stringParams(names: [$name])[$name] ?? null);
	}//end stringParam()

}//end class
