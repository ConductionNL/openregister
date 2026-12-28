<?php

/**
 * Lists, confirms and rejects grants held for a second administrator.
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
use OCA\OpenRegister\Controller\Support\HardeningHeldGrantServices;
use OCA\OpenRegister\Controller\Support\HeldGrantApplier;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\LastAdministratorGuard;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredExceptionInterface;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Administrator-only. Confirming and rejecting need an elevated session and a
 * different administrator than the one who made the grant. A confirmed grant
 * is applied to the register or schema as it was asked, and written to the
 * access change log like any authorization edit; the hold, the confirmation
 * and the rejection are on the audit trail (GrantHold).
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Applies a grant to either kind of definition and logs it.
 */
class HardeningHeldGrantController extends Controller {

	/**
	 * The held grants.
	 *
	 * @var GrantHold
	 */
	private readonly GrantHold $holds;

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
	 * Reads and writes the grant's register or schema.
	 *
	 * @var HeldGrantApplier
	 */
	private readonly HeldGrantApplier $applier;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request  The HTTP request.
	 * @param HardeningHeldGrantServices $services The controller's services.
	 */
	public function __construct(IRequest $request, HardeningHeldGrantServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->holds       = $services->holds;
		$this->elevation   = $services->elevation;
		$this->userSession = $services->userSession;
		$this->applier     = $services->applier;
	}//end __construct()

	/**
	 * Every grant waiting for a second administrator, with the threshold in force.
	 *
	 * @return JSONResponse The held grants, by id.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function index(): JSONResponse {
		return new JSONResponse(data: ['threshold' => $this->holds->threshold(), 'heldGrants' => (object) $this->holds->all()]);
	}//end index()

	/**
	 * Confirm a held grant and apply it.
	 *
	 * @param string $id The held grant.
	 *
	 * @return JSONResponse The applied grant, or the refusal.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter.
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function confirm(string $id): JSONResponse {
		$refusal = $this->confirmRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$held = $this->confirmHeld(id: $id);
		if ($held instanceof JSONResponse) {
			return $held;
		}

		$this->applier->apply(held: $held);

		return new JSONResponse(data: ['id' => $id, 'confirmed' => true, 'kind' => $held['kind'], 'targetId' => $held['targetId']]);
	}//end confirm()

	/**
	 * Why the held grant cannot be confirmed: it is not pending, or confirming it would remove the last administrator; null when it can.
	 *
	 * @param string $id The held grant id.
	 *
	 * @return JSONResponse|null
	 */
	private function confirmRefusal(string $id): ?JSONResponse {
		$refusal = $this->settleRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->lastAdministratorAnswer(held: $this->holds->all()[$id]);
	}//end confirmRefusal()

	/**
	 * Confirm the held grant as the current user.
	 *
	 * @param string $id The held grant id.
	 *
	 * @return array<string, mixed>|JSONResponse The confirmed grant, or a 403/404 refusal.
	 */
	private function confirmHeld(string $id): array|JSONResponse {
		try {
			$held = $this->holds->confirm(id: $id, confirmedBy: $this->currentUserId());
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($held === null) {
			return new JSONResponse(data: ['error' => 'No such held grant.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $held;
	}//end confirmHeld()

	/**
	 * The answer that refuses a confirmation: 409 when it would leave no administrator, 404 when the target is gone.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return JSONResponse|null The refusal, or null when the grant may be confirmed.
	 */
	private function lastAdministratorAnswer(array $held): ?JSONResponse {
		try {
			$guard = $this->lastAdministratorRefusal(held: $held);
		} catch (DoesNotExistException $gone) {
			return new JSONResponse(data: ['error' => 'The register or schema this grant targets no longer exists.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($guard === null) {
			return null;
		}

		return new JSONResponse(data: $guard, statusCode: Http::STATUS_CONFLICT);
	}//end lastAdministratorAnswer()

	/**
	 * Reject a held grant; nothing is applied.
	 *
	 * @param string $id The held grant.
	 *
	 * @return JSONResponse The rejection, or the refusal.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter.
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function reject(string $id): JSONResponse {
		$refusal = $this->settleRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$held = $this->holds->reject(id: $id, rejectedBy: $this->currentUserId());
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($held === null) {
			return new JSONResponse(data: ['error' => 'No such held grant.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: ['id' => $id, 'rejected' => true]);
	}//end reject()

	/**
	 * Why a held grant cannot be settled now: a stale session, or no such grant.
	 *
	 * @param string $id The held grant.
	 *
	 * @return JSONResponse|null The refusal, or null when it may be settled.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter.
	 */
	private function settleRefusal(string $id): ?JSONResponse {
		try {
			$this->elevation->requireElevated();
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		}

		if (isset($this->holds->all()[$id]) === false) {
			return new JSONResponse(data: ['error' => 'No such held grant.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end settleRefusal()

	/**
	 * The last-administrator refusal against the definition as it is stored now.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return array<string, string>|null The refusal, or null.
	 *
	 * @throws DoesNotExistException When the register or schema the grant targets is gone; confirm() answers 404.
	 */
	private function lastAdministratorRefusal(array $held): ?array {
		return LastAdministratorGuard::refusal(
			definition: ['kind' => $held['kind'], 'name' => (string) $held['name'], 'stored' => $this->applier->storedAuthorization(held: $held)],
			document: ['authorization' => $held['authorization']]
		);
	}//end lastAdministratorRefusal()

	/**
	 * The signed-in administrator's account.
	 *
	 * @return string The account, empty without a session.
	 */
	private function currentUserId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end currentUserId()
}//end class
