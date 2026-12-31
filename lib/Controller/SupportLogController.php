<?php

/**
 * OpenRegister support log controller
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
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\SupportLogControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * GET /api/support/log: redacted Nextcloud log lines for a bug report, admin only.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 *
 * @psalm-suppress UnusedClass
 */
class SupportLogController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request  The request
	 * @param SupportLogControllerServices $services The controller's collaborators
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly SupportLogControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Redacted log lines filtered by `requestIds`, `minutes` and `limit`.
	 *
	 * The admin check runs before the parameters are read and before any log read,
	 * on top of the framework's admin requirement.
	 *
	 * @auth admin-only The Nextcloud log is server-wide and only an administrator may read it
	 *
	 * @return JSONResponse 200 with `lines`, 400 on invalid parameters, 403 for a non-admin
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function log(): JSONResponse {
		$uid = $this->adminUid();
		if ($uid === null) {
			return new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		try {
			$query = $this->services->parser->parse(request: $this->request);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(['error' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['lines' => $this->services->logs->lines(query: $query, requesterUid: $uid)]);
	}//end log()

	/**
	 * The uid of the caller when that caller is an admin.
	 *
	 * @return string|null The uid, or null for a guest or a non-admin
	 */
	private function adminUid(): ?string {
		$user = $this->services->userSession->getUser();
		if ($user === null || $this->services->groupManager->isAdmin($user->getUID()) === false) {
			return null;
		}

		return $user->getUID();
	}//end adminUid()
}//end class
