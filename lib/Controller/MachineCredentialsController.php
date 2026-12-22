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
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\MachineCredentialAudit;
use OCA\OpenRegister\Controller\Support\MachineCredentialTokens;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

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
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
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
	 * Token grants of the credentials.
	 *
	 * @var MachineCredentialTokens
	 */
	private readonly MachineCredentialTokens $tokens;

	/**
	 * Audit trail writer.
	 *
	 * @var MachineCredentialAudit
	 */
	private readonly MachineCredentialAudit $audit;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request     The request.
	 * @param IUserSession               $userSession The calling administrator.
	 * @param MachineCredentialsServices $services    Accounts, passwords, grants and platform.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly MachineCredentialsServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->tokens = new MachineCredentialTokens(services: $services);
		$this->audit  = new MachineCredentialAudit(userSession: $userSession, platform: $services->platform);
	}//end __construct()

	/**
	 * Every service account with its owner, contact, purpose and tokens.
	 *
	 * @return JSONResponse `{results: [{uid, name, ownerGroup, contactName, contactEmail, purpose,
	 *                      createdBy, enabled, tokens: [{tokenId, label, grant, expiresAt, lastUsed}]}]}`;
	 *                      403 for a non-administrator.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 *
	 * @auth admin-only Nextcloud's default admin check on the route, and isAdministrator() again in the body.
	 */
	public function index(): JSONResponse {
		if ($this->isAdministrator() === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'Only an administrator manages machine credentials');
		}

		$tokensByUser = $this->tokens->tokenIdsByUser();
		$results      = [];
		foreach ($this->services->accounts->serviceAccounts() as $uid) {
			$account = $this->listedAccount(uid: $uid, tokenIds: ($tokensByUser[$uid] ?? []));
			if ($account !== null) {
				$results[] = $account;
			}
		}

		return new JSONResponse(data: ['results' => $results]);
	}//end index()


	/**
	 * One service account as the list shows it: its description, whether it is enabled, and its tokens.
	 *
	 * @param string       $uid      The service account
	 * @param list<string> $tokenIds The ids of its stored token grants
	 *
	 * @return array<string, mixed>|null Null when the account is no longer described
	 */
	private function listedAccount(string $uid, array $tokenIds): ?array {
		$account = $this->services->accounts->describe(uid: $uid);
		if ($account === []) {
			return null;
		}

		$account['enabled'] = ($this->services->platform->users->get($uid)?->isEnabled() ?? false);
		$account['tokens']  = $this->tokens->tokensOf(uid: $uid, tokenIds: $tokenIds);

		return $account;
	}//end listedAccount()

	/**
	 * Provision a service account and issue its token.
	 *
	 * The grant is judged before anything is created, so a refused grant
	 * leaves no account behind.
	 *
	 * @return JSONResponse 201 `{account, tokenId, token, grant}`; 403 or 422 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 *
	 * @auth admin-only Nextcloud's default admin check on the route, and isAdministrator() again in the body.
	 */
	public function create(): JSONResponse {
		if ($this->isAdministrator() === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'Only an administrator manages machine credentials');
		}

		$issue = $this->tokens->issueFrom(request: $this->request);
		if ($issue === null) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'A machine credential needs a grant');
		}

		return $this->createFor(issue: $issue);
	}//end create()

	/**
	 * Validate the grant, provision the service account and issue its credential.
	 *
	 * @param TokenGrantIssue $issue The grant being issued, with the issuer's verbs and the moment of issue
	 *
	 * @return JSONResponse 201 with the credential, or 422 when the grant or the account is refused
	 */
	private function createFor(TokenGrantIssue $issue): JSONResponse {
		$refusal = $this->services->grants->validator->refusalFor(issue: $issue);
		if ($refusal !== null) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $refusal);
		}

		try {
			$account = $this->services->accounts->provision(request: $this->accountRequest(), createdBy: $this->currentUid());
		} catch (InvalidArgumentException $invalid) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $invalid->getMessage());
		}

		return $this->issueTo(account: $account, issue: $issue);
	}//end createFor()

	/**
	 * Issue the credential of a provisioned account, audit it and answer it once.
	 *
	 * @param array<string, mixed> $account The provisioned service account
	 * @param TokenGrantIssue      $issue   The validated grant being issued
	 *
	 * @return JSONResponse 201 with the account, the token and its grant
	 */
	private function issueTo(array $account, TokenGrantIssue $issue): JSONResponse {
		$issued = $this->tokens->storeToken(account: $account, issue: $issue, actor: $this->currentUid());
		$this->audit->record(
			action: self::ACTION_ISSUED,
			changed: ['account' => $account['uid'], 'ownerGroup' => $account['ownerGroup'], 'tokenId' => $issued['tokenId'], 'grant' => $issue->grant]
		);

		return new JSONResponse(
			data: ['account' => $account, 'tokenId' => $issued['tokenId'], 'token' => $issued['token'], 'grant' => $issue->grant],
			statusCode: Http::STATUS_CREATED
		);
	}//end issueTo()


	/**
	 * The signed-in user's id, or an empty string when nobody is signed in.
	 *
	 * @return string
	 */
	private function currentUid(): string {
		return (string)$this->userSession->getUser()?->getUID();
	}//end currentUid()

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
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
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
		$this->tokens->removeGrantsOf(uid: $id);
		$this->services->platform->users->get($id)?->setEnabled(false);
		$this->audit->record(action: self::ACTION_REVOKED, changed: ['account' => $id]);

		return new JSONResponse(data: ['id' => $id, 'revoked' => true]);
	}//end destroy()





	/**
	 * The account details from the request.
	 *
	 * @return ServiceAccountRequest The name, owner group, contact and purpose.
	 */
	private function accountRequest(): ServiceAccountRequest {
		return new ServiceAccountRequest(
			name: $this->textParam(key: 'name'),
			ownerGroup: $this->textParam(key: 'ownerGroup'),
			contactName: $this->textParam(key: 'contactName'),
			contactEmail: $this->textParam(key: 'contactEmail'),
			purpose: $this->textParam(key: 'purpose')
		);
	}//end accountRequest()

	/**
	 * A request parameter as text; anything that is not a string reads as empty.
	 *
	 * @param string $key The parameter name
	 *
	 * @return string
	 */
	private function textParam(string $key): string {
		$value = $this->request->getParam($key);
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end textParam()

	/**
	 * Whether the caller is an administrator.
	 *
	 * @return bool True for an administrator.
	 */
	private function isAdministrator(): bool {
		$uid = $this->userSession->getUser()?->getUID();

		return $uid !== null && $this->services->platform->groups->isAdmin($uid) === true;
	}//end isAdministrator()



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
