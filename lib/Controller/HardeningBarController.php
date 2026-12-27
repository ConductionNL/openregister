<?php

/**
 * Administer reversible bars on an account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredExceptionInterface;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Lists, makes and lifts bars. Administrator-only; making and lifting need an elevated session.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class HardeningBarController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request     The incoming request.
	 * @param PrincipalBars             $bars        The bars.
	 * @param ElevationServiceInterface $elevation   Guards the writes with a fresh sign-in.
	 * @param IUserSession              $userSession The administrator.
	 * @param IUserManager              $users       Checks the account exists.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PrincipalBars $bars,
		private readonly ElevationServiceInterface $elevation,
		private readonly IUserSession $userSession,
		private readonly IUserManager $users,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Every bar in force.
	 *
	 * @return JSONResponse The bars, by account.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function index(): JSONResponse {
		return new JSONResponse(data: ['bars' => (object) $this->bars->all()]);
	}//end index()

	/**
	 * Bar an account, with the reason in the body.
	 *
	 * @param string $userId The account.
	 *
	 * @return JSONResponse The bar, or the refusal.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function bar(string $userId): JSONResponse {
		try {
			$this->elevation->requireElevated();
			return $this->barAccount(userId: $userId);
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
	}//end bar()

	/**
	 * Bar an existing account, with the request's reason, by the signed-in user.
	 *
	 * @param string $userId The account to bar.
	 *
	 * @return JSONResponse The bar, or 404 for an unknown account.
	 *
	 * @throws InvalidArgumentException When the bar is refused.
	 */
	private function barAccount(string $userId): JSONResponse {
		if ($this->users->userExists($userId) === false) {
			return new JSONResponse(data: ['error' => 'No such account.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$bar = $this->bars->bar(
			userId: $userId,
			reason: (string) ($this->request->getParam('reason') ?? ''),
			barredBy: ($this->userSession->getUser()?->getUID() ?? '')
		);

		return new JSONResponse(data: ['userId' => $userId] + $bar);
	}//end barAccount()

	/**
	 * Lift the bar on an account.
	 *
	 * @param string $userId The account.
	 *
	 * @return JSONResponse 200 when lifted, 404 when the account was not barred.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function lift(string $userId): JSONResponse {
		try {
			$this->elevation->requireElevated();
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($this->bars->lift(userId: $userId, liftedBy: ($this->userSession->getUser()?->getUID() ?? '')) === false) {
			return new JSONResponse(data: ['error' => 'This account is not barred.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: ['userId' => $userId, 'lifted' => true]);
	}//end lift()
}//end class
