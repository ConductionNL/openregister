<?php

/**
 * OpenRegister support diagnostics controller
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

use OCA\OpenRegister\Controller\Support\SupportDiagnosticsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * GET /api/support/diagnostics: the environment summary behind the "report a bug"
 * dialog. Any logged-in user gets the Nextcloud version and the enabled Conduction
 * apps; an admin gets every enabled app.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 *
 * @psalm-suppress UnusedClass
 */
class SupportDiagnosticsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                             $request  The request
	 * @param SupportDiagnosticsControllerServices $services The controller's collaborators
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly SupportDiagnosticsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The Nextcloud version and the enabled apps the caller may see.
	 *
	 * NoAdminRequired: every user may report a bug. The admin check below decides
	 * how many apps are listed; the response names no object and holds no user data.
	 *
	 * @return JSONResponse 200 with `nextcloud`, `apps` and `isAdmin`
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	#[NoAdminRequired]
	public function diagnostics(): JSONResponse {
		$user    = $this->services->userSession->getUser();
		$isAdmin = $user !== null && $this->services->groupManager->isAdmin($user->getUID()) === true;

		return new JSONResponse($this->services->diagnostics->report(isAdmin: $isAdmin));
	}//end diagnostics()
}//end class
