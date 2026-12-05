<?php

/**
 * Machine credentials an administrator manages.
 *
 * Provisions a service account with an owner group, contact and purpose,
 * issues its app password with a required grant and end date, lists every
 * service account with its tokens, and revokes one with immediate effect.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use OCA\OpenRegister\Service\Rbac\AuditEntryRecorder;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * POST, GET and DELETE /api/admin/machine-credentials.
 *
 * 🔑 ADMINISTRATOR ONLY, CHECKED TWICE. The routes carry no
 * `NoAdminRequired`, so Nextcloud's middleware refuses a non-administrator
 * first; the controller asks again so a wiring mistake cannot open it.
 *
 * 🔑 THE TOKEN IS SHOWN ONCE. Only the create answer carries it; it is not
 * stored by OpenRegister and the list never returns it.
 *
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
class MachineCredentialsController extends Controller {

	/**
	 * Audit action for an issued credential.
	 *
	 * @var string
	 */
	public const ACTION_ISSUED = 'machine-credential.issued';

	/**
	 * Audit action for a revoked credential.
	 *
	 * @var string
	 */
	public const ACTION_REVOKED = 'machine-credential.revoked';

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request     The request.
	 * @param IUserSession               $userSession The calling administrator.
	 * @param MachineCredentialsServices $services    Accounts, passwords, grants, validator and audit.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly MachineCredentialsServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Every service account with its owner, contact, purpose and tokens.
	 *
	 * @return JSONResponse `{results: [{uid, name, ownerGroup, contactName, contactEmail, purpose,
	 *                      createdBy, enabled, tokens: [{tokenId, label, grant, expiresAt, lastUsed}]}]}`;
	 *                      403 for a non-administrator.
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 *
	 * @auth admin-only Nextcloud's default admin check on the route, and isAdministrator() again in the body.
	 */
	public function index(): JSONResponse {
		if ($this->isAdministrator() === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'Only an administrator manages machine credentials');
		}

		$tokensByUser = [];
		foreach ($this->services->grants->all() as $entry) {
			$tokensByUser[$entry['uid']][] = $entry['tokenId'];
		}

		$results = [];
		foreach ($this->services->accounts->serviceAccounts() as $uid) {
			$account = $this->services->accounts->describe(uid: $uid);
			if ($account === []) {
				continue;
			}

			$account['enabled'] = ($this->services->users->get($uid)?->isEnabled() ?? false);
			$account['tokens']  = $this->tokensOf(uid: $uid, tokenIds: ($tokensByUser[$uid] ?? []));
			$results[]          = $account;
		}

		return new JSONResponse(data: ['results' => $results]);
	}//end index()

	/**
	 * Provision a service account and issue its token.
	 *
	 * The grant is judged before anything is created, so a refused grant
	 * leaves no account behind.
	 *
	 * @return JSONResponse 201 `{account, tokenId, token, grant}`; 403 or 422 when refused.
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 *
	 * @auth admin-only Nextcloud's default admin check on the route, and isAdministrator() again in the body.
	 */
	public function create(): JSONResponse {
		if ($this->isAdministrator() === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'Only an administrator manages machine credentials');
		}

		$grant = $this->request->getParam(TokenGrant::KEY);
		if (is_array($grant) === false) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'A machine credential needs a grant');
		}

		$now     = new DateTimeImmutable();
		$refusal = $this->services->validator->refusalFor(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->catalogue->verbs(), now: $now)
		);
		if ($refusal !== null) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $refusal);
		}

		$admin = (string)$this->userSession->getUser()?->getUID();
		try {
			$account = $this->services->accounts->provision(request: $this->accountRequest(), createdBy: $admin);
		} catch (InvalidArgumentException $invalid) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $invalid->getMessage());
		}

		$issued = $this->services->passwords->issue(uid: $account['uid'], name: 'OpenRegister machine credential');
		$this->services->grants->write(
			uid: $account['uid'],
			tokenId: $issued['tokenId'],
			grant: $grant,
			actor: $admin,
			now: $now,
			label: $account['name']
		);
		$this->audit(
			action: self::ACTION_ISSUED,
			changed: ['account' => $account['uid'], 'ownerGroup' => $account['ownerGroup'], 'tokenId' => $issued['tokenId'], 'grant' => $grant]
		);

		return new JSONResponse(
			data: [
				'account' => $account,
				'tokenId' => $issued['tokenId'],
				'token'   => $issued['token'],
				'grant'   => $grant,
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end create()

	/**
	 * Revoke a service account's credentials with immediate effect.
	 *
	 * Every app password of the account is invalidated, its grants are taken
	 * off and the account is disabled, so a call with the old token is
	 * refused from the next request on.
	 *
	 * @param string $id The service account's user id.
	 *
	 * @return JSONResponse `{id, revoked: true}`; 403 or 404 when refused.
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 *
	 * @auth admin-only Nextcloud's default admin check on the route, and isAdministrator() again in the body.
	 */
	public function destroy(string $id): JSONResponse {
		if ($this->isAdministrator() === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'Only an administrator manages machine credentials');
		}

		if ($this->services->accounts->isServiceAccount(uid: $id) === false) {
			return self::refusal(status: Http::STATUS_NOT_FOUND, message: 'No service account with this id');
		}

		$this->services->passwords->revokeAll(uid: $id);
		foreach ($this->services->grants->all() as $entry) {
			if ($entry['uid'] === $id) {
				$this->services->grants->remove(uid: $id, tokenId: $entry['tokenId']);
			}
		}

		$this->services->users->get($id)?->setEnabled(false);
		$this->audit(action: self::ACTION_REVOKED, changed: ['account' => $id]);

		return new JSONResponse(data: ['id' => $id, 'revoked' => true]);
	}//end destroy()

	/**
	 * The tokens of one account, with grant, expiry and last use.
	 *
	 * @param string       $uid      The account.
	 * @param list<string> $tokenIds Its token ids that carry a grant.
	 *
	 * @return list<array<string, mixed>> The tokens.
	 */
	private function tokensOf(string $uid, array $tokenIds): array {
		$tokens = [];
		foreach ($tokenIds as $tokenId) {
			$record = $this->services->grants->read(uid: $uid, tokenId: $tokenId);
			if ($record === null) {
				continue;
			}

			$grant     = $record['grant'] ?? null;
			$expiresAt = null;
			if (is_array($grant) === true) {
				$expiresAt = ($grant['expiresAt'] ?? null);
			}

			$tokens[] = [
				'tokenId'   => $tokenId,
				'label'     => ($record['label'] ?? null),
				'grant'     => $grant,
				'expiresAt' => $expiresAt,
				'lastUsed'  => $this->services->passwords->lastUsed(tokenId: $tokenId),
			];
		}

		return $tokens;
	}//end tokensOf()

	/**
	 * The account details from the request.
	 *
	 * @return ServiceAccountRequest The name, owner group, contact and purpose.
	 */
	private function accountRequest(): ServiceAccountRequest {
		$read = function (string $key): string {
			$value = $this->request->getParam($key);
			if (is_string($value) === false) {
				return '';
			}

			return $value;
		};

		return new ServiceAccountRequest(
			name: $read('name'),
			ownerGroup: $read('ownerGroup'),
			contactName: $read('contactName'),
			contactEmail: $read('contactEmail'),
			purpose: $read('purpose')
		);
	}//end accountRequest()

	/**
	 * Whether the caller is an administrator.
	 *
	 * @return bool True for an administrator.
	 */
	private function isAdministrator(): bool {
		$uid = $this->userSession->getUser()?->getUID();

		return $uid !== null && $this->services->groups->isAdmin($uid) === true;
	}//end isAdministrator()

	/**
	 * Write one administrative audit row; a failed write is logged, not raised.
	 *
	 * @param string               $action  The action.
	 * @param array<string, mixed> $changed What was done.
	 *
	 * @return void
	 */
	private function audit(string $action, array $changed): void {
		$user = $this->userSession->getUser();
		$row  = new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			action: $action,
			user: (string)$user?->getUID(),
			userName: (string)$user?->getDisplayName(),
			changed: $changed,
			created: new DateTimeImmutable()
		);

		try {
			(new AuditEntryRecorder(trail: $this->services->trail, logger: $this->services->logger))->record(
				entries: [$row],
				failure: '[MachineCredentialsController] Could not record a machine credential change; the change itself was made'
			);
		} catch (Throwable $unexpected) {
			$this->services->logger->error(message: $unexpected->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
		}
	}//end audit()

	/**
	 * A refusal response.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message Why.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function refusal(int $status, string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
