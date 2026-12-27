<?php

/**
 * OpenRegister RedactionReviewMarkController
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
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTime;
use OCA\OpenRegister\Controller\Support\RedactionReviewCaller;
use OCA\OpenRegister\Controller\Support\RedactionReviewMarkServices;
use OCA\OpenRegister\Db\RedactionReviewMark;
use OCA\OpenRegister\Service\Anonymisation\RedactionRunFingerprint;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Records that a person checked a file's detection run.
 *
 * Only a signed-in person may: a call without a user session, or one made
 * with an app password, is refused. The mark names them, the moment and the
 * fingerprint of the run they checked.
 */
class RedactionReviewMarkController extends Controller {

	/**
	 * The session key Nextcloud keeps an app password under (as
	 * Service\Audit\TokenResolver::SESSION_KEY), restated so this Files
	 * controller does not reach into the Compliance area.
	 */
	private const APP_PASSWORD_SESSION_KEY = 'app_password';

	/**
	 * Constructor.
	 *
	 * @param string                      $appName  The app name.
	 * @param IRequest                    $request  The request.
	 * @param RedactionReviewCaller       $caller   The signed-in person and their session.
	 * @param RedactionReviewMarkServices $services File access, detections and stored marks.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly RedactionReviewCaller $caller,
		private readonly RedactionReviewMarkServices $services,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Record a review mark on a file.
	 *
	 * @param int $fileId The file.
	 *
	 * @return JSONResponse 201 with the mark, 403 for a caller that is not a signed-in person, 404 when the file cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.2
	 */
	#[NoAdminRequired]
	public function create(int $fileId): JSONResponse {
		$user = $this->caller->userSession->getUser();
		if ($user === null || $this->isTokenLogin() === true) {
			return new JSONResponse(
				data: ['error' => 'person-required', 'message' => 'Only a signed-in person can check a document.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		if ($this->services->fileAccess->mayOpen(fileId: $fileId) === false) {
			return new JSONResponse(data: ['error' => 'not_found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$stored = $this->services->marks->insert(entity: $this->newMark(fileId: $fileId, checkedBy: $user->getUID()));

		return new JSONResponse(data: $stored->jsonSerialize(), statusCode: Http::STATUS_CREATED);
	}//end create()

	/**
	 * A new, unsaved review mark on a file, by this person, now, over the file's current detections.
	 *
	 * @param int    $fileId    The file.
	 * @param string $checkedBy The person who checked it.
	 *
	 * @return RedactionReviewMark The mark.
	 */
	private function newMark(int $fileId, string $checkedBy): RedactionReviewMark {
		$mark = new RedactionReviewMark();
		$mark->setFileId($fileId);
		$mark->setRunFingerprint(RedactionRunFingerprint::of(detections: $this->services->relations->findDetectionsForReview(fileId: $fileId)));
		$mark->setCheckedBy($checkedBy);
		$mark->setCheckedAt(new DateTime());

		return $mark;
	}//end newMark()

	/**
	 * Whether this request was signed in with an app password rather than by a person in a session.
	 *
	 * A session that cannot be read counts as one: the mark names a person, so doubt refuses.
	 *
	 * @return bool True for an app-password (machine) login.
	 */
	private function isTokenLogin(): bool {
		try {
			$password = $this->caller->session->get(self::APP_PASSWORD_SESSION_KEY);
		} catch (Throwable $unreadable) {
			return true;
		}

		return (is_string($password) === true && $password !== '');
	}//end isTokenLogin()
}//end class
