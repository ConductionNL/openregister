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
use OCA\OpenRegister\Controller\Support\HardeningBarServices;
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
	 * The bars.
	 *
	 * @var PrincipalBars
	 */
	private readonly PrincipalBars $bars;

	/**
	 * Guards the writes with a fresh sign-in.
	 *
	 * @var ElevationServiceInterface
	 */
	private readonly ElevationServiceInterface $elevation;

	/**
	 * The administrator.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Checks the account exists.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $users;

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request  The HTTP request.
	 * @param HardeningBarServices $services The controller's services.
	 */
	public function __construct(IRequest $request, HardeningBarServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->bars        = $services->bars;
		$this->elevation   = $services->elevation;
		$this->userSession = $services->userSession;
		$this->users       = $services->users;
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
			if ($this->users->userExists($userId) === false) {
				return new JSONResponse(data: ['error' => 'No such account.'], statusCode: Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse(data: ['userId' => $userId] + $this->barAccount(userId: $userId));
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
	}//end bar()

	/**
	 * Bar the account with the reason the caller gave, naming the caller as who barred it.
	 *
	 * @param string $userId The account.
	 *
	 * @return array<string, mixed> The bar.
	 *
	 * @throws InvalidArgumentException When the bar is refused, for example for a blank reason.
	 */
	private function barAccount(string $userId): array {
		return $this->bars->bar(
			userId: $userId,
			reason: (string) ($this->request->getParam('reason') ?? ''),
			barredBy: ($this->userSession->getUser()?->getUID() ?? '')
		);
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
