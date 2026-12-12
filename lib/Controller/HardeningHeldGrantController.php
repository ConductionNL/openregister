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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\AuthorizationAuditService;
use OCA\OpenRegister\Service\AuthorizationChange;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredExceptionInterface;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Kernel\Contracts\LastAdministratorGuard;
use OCA\OpenRegister\Service\RegisterServiceInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * Constructor.
	 *
	 * @param IRequest                         $request        The incoming request.
	 * @param GrantHold                        $holds          The held grants.
	 * @param ElevationServiceInterface        $elevation      Guards the writes with a fresh sign-in.
	 * @param IUserSession                     $userSession    The administrator.
	 * @param RegisterServiceInterface         $registers      Applies a register grant.
	 * @param SchemaMapperInterface            $schemas        Applies a schema grant.
	 * @param RegisterCacheHandlerInterface    $registerCache  Dropped after a register grant.
	 * @param AuthorizationAuditService        $registerLog    Records an applied register grant.
	 * @param AuthorizationAuditService        $schemaLog      Records an applied schema grant.
	 * @param LoggerInterface                  $logger         Records a log row that could not be written.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Every collaborator of applying a confirmed grant.
	 */
	public function __construct(
		IRequest $request,
		private readonly GrantHold $holds,
		private readonly ElevationServiceInterface $elevation,
		private readonly IUserSession $userSession,
		private readonly RegisterServiceInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterCacheHandlerInterface $registerCache,
		private readonly AuthorizationAuditService $registerLog,
		private readonly AuthorizationAuditService $schemaLog,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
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
		$refusal = $this->settleRefusal(id: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		$held  = $this->holds->all()[$id];
		$guard = $this->lastAdministratorRefusal(held: $held);
		if ($guard !== null) {
			return new JSONResponse(data: $guard, statusCode: Http::STATUS_CONFLICT);
		}

		try {
			$held = $this->holds->confirm(id: $id, confirmedBy: $this->currentUserId());
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($held === null) {
			return new JSONResponse(data: ['error' => 'No such held grant.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$this->apply(held: $held);

		return new JSONResponse(data: ['id' => $id, 'confirmed' => true, 'kind' => $held['kind'], 'targetId' => $held['targetId']]);
	}//end confirm()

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
	 */
	private function lastAdministratorRefusal(array $held): ?array {
		return LastAdministratorGuard::refusal(
			kind: $held['kind'],
			name: (string) $held['name'],
			stored: $this->storedAuthorization(held: $held),
			document: ['authorization' => $held['authorization']]
		);
	}//end lastAdministratorRefusal()

	/**
	 * The authorization block the held grant's register or schema holds now.
	 *
	 * @param array<string, mixed> $held The held grant.
	 *
	 * @return array|null The stored block.
	 */
	private function storedAuthorization(array $held): ?array {
		if ($held['kind'] === 'register') {
			return $this->registers->find(id: $held['targetId'], _multitenancy: false)->getAuthorization();
		}

		return $this->schemas->find(id: $held['targetId'], _multitenancy: false)->getAuthorization();
	}//end storedAuthorization()

	/**
	 * Write a confirmed grant to its register or schema and log the change.
	 *
	 * @param array<string, mixed> $held The confirmed grant.
	 *
	 * @return void
	 */
	private function apply(array $held): void {
		if ($held['kind'] === 'register') {
			$before  = $this->storedAuthorization(held: $held);
			$updated = $this->registers->updateFromArray(id: $held['targetId'], data: ['authorization' => $held['authorization']]);
			$this->registerCache->invalidate(registerId: $updated->getId());
			$this->log(
				write: fn () => $this->registerLog->recordRegisterChange(
					change: new AuthorizationChange(
						entityId: $updated->getId(),
						entityTitle: (string) $updated->getTitle(),
						before: $before,
						after: $updated->getAuthorization()
					)
				)
			);
			return;
		}

		$before  = $this->storedAuthorization(held: $held);
		$updated = $this->schemas->updateFromArray(id: $held['targetId'], object: ['authorization' => $held['authorization']]);
		$this->log(
			write: fn () => $this->schemaLog->recordSchemaChange(
				change: new AuthorizationChange(
					entityId: $updated->getId(),
					entityTitle: (string) $updated->getTitle(),
					before: $before,
					after: $updated->getAuthorization()
				)
			)
		);
	}//end apply()

	/**
	 * Write an access change log row; a failing log never undoes the applied grant.
	 *
	 * @param callable $write Writes the row.
	 *
	 * @return void
	 */
	private function log(callable $write): void {
		try {
			$write();
		} catch (Throwable $failure) {
			$this->logger->warning(
				message: '[HardeningHeldGrantController] A confirmed grant was applied but not written to the access change log',
				context: ['exception' => $failure->getMessage()]
			);
		}
	}//end log()

	/**
	 * The signed-in administrator's account.
	 *
	 * @return string The account, empty without a session.
	 */
	private function currentUserId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end currentUserId()
}//end class
