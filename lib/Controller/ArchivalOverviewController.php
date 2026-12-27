<?php

/**
 * OpenRegister Archival Overview Controller
 *
 * Serves the read the Archival page is built on, and its draw-up action.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Archival\ArchivalOverviewService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The archival overview endpoint.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalOverviewController extends Controller {

	/**
	 * The group that does the archiving work.
	 */
	private const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * Constructor.
	 *
	 * @param string                  $appName      The app name.
	 * @param IRequest                $request      The request.
	 * @param ArchivalOverviewService $overview     Gathers the overview.
	 * @param IUserSession            $userSession  Who is asking.
	 * @param IGroupManager           $groupManager Whether they may.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ArchivalOverviewService $overview,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The archiving work at a glance.
	 *
	 * GET /api/archival/overview
	 *
	 * @return JSONResponse The overview, or 401/403.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	#[NoAdminRequired]
	public function overview(): JSONResponse {
		$refusal = $this->refuseNonArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(data: $this->overview->overview(), statusCode: Http::STATUS_OK);
	}//end overview()

	/**
	 * Draw up a destruction list from every record eligible today.
	 *
	 * POST /api/archival/destruction-lists/draw-up
	 *
	 * @return JSONResponse 201 with the list, 422 when nothing is eligible, 409 when no list register is configured.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-can-be-drawn-up-from-the-page-req-aov-003
	 */
	#[NoAdminRequired]
	public function drawUp(): JSONResponse {
		$refusal = $this->refuseNonArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->drawnUp();
	}//end drawUp()

	/**
	 * Draw up the list for a caller who may: 409 without a list register, 422 when nothing is eligible.
	 *
	 * @return JSONResponse 201 with the list, or the 409 or 422 refusal.
	 */
	private function drawnUp(): JSONResponse {
		try {
			$created = $this->overview->drawUpList();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage(), 'configured' => false], statusCode: Http::STATUS_CONFLICT);
		}

		if ($created['list'] === null) {
			return new JSONResponse(
				data: ['error' => 'Nothing may be destroyed now, so no list was drawn up.', 'refused' => $created['refused']],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $this->listDrawnUp(created: $created);
	}//end drawnUp()

	/**
	 * The 201 answer for a list that was drawn up.
	 *
	 * @param array{list: array<string, mixed>, refused: array<int, array<string, string>>} $created The drawn-up list and the records refused from it.
	 *
	 * @return JSONResponse
	 */
	private function listDrawnUp(array $created): JSONResponse {
		return new JSONResponse(
			data: [
				'uuid' => ($created['list']['uuid'] ?? null),
				'status' => ($created['list']['status'] ?? null),
				'entryCount' => count(($created['list']['objects'] ?? [])),
				'refused' => $created['refused'],
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end listDrawnUp()

	/**
	 * Refuse anybody who is not an archivist or an admin.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 */
	private function refuseNonArchivist(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->mayArchive(uid: $user->getUID()) === false) {
			return new JSONResponse(data: ['error' => 'Insufficient rights: the archivist role is required'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseNonArchivist()

	/**
	 * Whether the user is an archivist or an admin.
	 *
	 * @param string $uid The user id.
	 *
	 * @return boolean
	 */
	private function mayArchive(string $uid): bool {
		return $this->groupManager->isInGroup($uid, self::ARCHIVIST_GROUP) === true || $this->groupManager->isAdmin($uid) === true;
	}//end mayArchive()
}//end class
