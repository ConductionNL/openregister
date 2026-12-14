<?php

/**
 * PrincipalReachController — the reach listing and the one revocation act.
 *
 * Two routes in the order an administrator uses them: see everything the
 * principal can reach, then take it away. The listing comes first by
 * construction, because D-5 says the list is shown before anything is removed
 * and an act carried out from a list nobody read is the one this surface
 * exists to prevent.
 *
 * ADMIN ONLY, AND DELIBERATELY NOT `@NoAdminRequired`. The other data-subject
 * surfaces run as an ordinary handler because they are scoped to what that
 * handler may already read. This one answers about ANOTHER account's whole
 * access across the instance and then removes it, which is an administrator's
 * act, so the framework's admin gate is the right guard rather than an in-body
 * check.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\PrincipalReachControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Rbac\PrincipalReachListerInterface;
use OCA\OpenRegister\Service\Rbac\ReachRevocationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;

/**
 * Lists and revokes everything one principal can reach.
 */
class PrincipalReachController extends Controller {
	/**
	 * The listing.
	 *
	 * @var PrincipalReachListerInterface
	 */
	private readonly PrincipalReachListerInterface $reach;

	/**
	 * The one act.
	 *
	 * @var ReachRevocationServiceInterface
	 */
	private readonly ReachRevocationServiceInterface $revocation;

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request  The request.
	 * @param PrincipalReachControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		PrincipalReachControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->reach = $services->reach;
		$this->revocation = $services->revocation;
	}//end __construct()

	/**
	 * GET /api/rbac/reach/{principal} — everything this account can reach.
	 *
	 * Reads only. The entries carry the source of each grant and whether a
	 * revocation can remove it, so the retained half is visible before the act
	 * rather than discovered after it.
	 *
	 * @param string $principal The account to report on.
	 *
	 * @return JSONResponse The reach listing.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function show(string $principal): JSONResponse {
		$principal = trim($principal);
		if ($principal === '') {
			return $this->principalRequired();
		}

		return new JSONResponse(data: $this->reach->listFor(principal: $principal));
	}//end show()

	/**
	 * POST /api/rbac/reach/{principal}/revoke — take all of it away, once.
	 *
	 * Body: `reason` (optional, recorded with the act).
	 *
	 * @param string $principal The account losing its reach.
	 *
	 * @return JSONResponse One record naming every grant removed and every one retained.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function revoke(string $principal): JSONResponse {
		$principal = trim($principal);
		if ($principal === '') {
			return $this->principalRequired();
		}

		return new JSONResponse(
			data: $this->revocation->revokeAll(
				principal: $principal,
				reason: trim((string)($this->request->getParam(key: 'reason') ?? ''))
			)
		);
	}//end revoke()

	/**
	 * The 400 for a blank principal.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function principalRequired(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'principal is required'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end principalRequired()
}//end class
