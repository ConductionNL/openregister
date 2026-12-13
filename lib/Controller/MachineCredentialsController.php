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

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use OCA\OpenRegister\Service\Rbac\AuditEntryRecorder;
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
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

		$tokensByUser = $this->tokenIdsByUser();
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
	 * The ids of every stored token grant, per user.
	 *
	 * @return array<string, list<string>>
	 */
	private function tokenIdsByUser(): array {
		$tokensByUser = [];
		foreach ($this->services->grants->store->all() as $entry) {
			$tokensByUser[$entry['uid']][] = $entry['tokenId'];
		}

		return $tokensByUser;
	}//end tokenIdsByUser()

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
		$account['tokens']  = $this->tokensOf(uid: $uid, tokenIds: $tokenIds);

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

		$grant = $this->request->getParam(TokenGrant::KEY);
		if (is_array($grant) === false) {
			return self::refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'A machine credential needs a grant');
		}

		return $this->createFor(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->grants->catalogue->verbs(), now: new DateTimeImmutable())
		);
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
		$issued = $this->storeToken(account: $account, issue: $issue);
		$this->audit(
			action: self::ACTION_ISSUED,
			changed: ['account' => $account['uid'], 'ownerGroup' => $account['ownerGroup'], 'tokenId' => $issued['tokenId'], 'grant' => $issue->grant]
		);

		return new JSONResponse(
			data: ['account' => $account, 'tokenId' => $issued['tokenId'], 'token' => $issued['token'], 'grant' => $issue->grant],
			statusCode: Http::STATUS_CREATED
		);
	}//end issueTo()

	/**
	 * Issue the account's app password and keep the grant on the issued token.
	 *
	 * @param array<string, mixed> $account The provisioned service account
	 * @param TokenGrantIssue      $issue   The validated grant being issued
	 *
	 * @return array{tokenId: string, token: string} The issued token
	 */
	private function storeToken(array $account, TokenGrantIssue $issue): array {
		$issued = $this->services->passwords->issue(uid: $account['uid'], name: 'OpenRegister machine credential');
		$this->services->grants->store->write(
			token: new PersonalTokenRef(uid: $account['uid'], tokenId: $issued['tokenId']),
			issue: new TokenGrantWrite(grant: $issue->grant, actor: $this->currentUid(), now: $issue->now, label: $account['name'])
		);

		return $issued;
	}//end storeToken()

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
		$this->removeGrantsOf(uid: $id);
		$this->services->platform->users->get($id)?->setEnabled(false);
		$this->audit(action: self::ACTION_REVOKED, changed: ['account' => $id]);

		return new JSONResponse(data: ['id' => $id, 'revoked' => true]);
	}//end destroy()

	/**
	 * Remove every stored token grant of one user.
	 *
	 * @param string $uid The user whose grants go
	 *
	 * @return void
	 */
	private function removeGrantsOf(string $uid): void {
		foreach ($this->services->grants->store->all() as $entry) {
			if ($entry['uid'] === $uid) {
				$this->services->grants->store->remove(uid: $uid, tokenId: $entry['tokenId']);
			}
		}
	}//end removeGrantsOf()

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
			$token = $this->tokenOf(uid: $uid, tokenId: $tokenId);
			if ($token !== null) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokensOf()

	/**
	 * One token as the list shows it, or null when no grant is stored for it.
	 *
	 * @param string $uid     The service account
	 * @param string $tokenId The token
	 *
	 * @return array<string, mixed>|null
	 */
	private function tokenOf(string $uid, string $tokenId): ?array {
		$record = $this->services->grants->store->read(uid: $uid, tokenId: $tokenId);
		if ($record === null) {
			return null;
		}

		$grant = $record['grant'] ?? null;

		return [
			'tokenId'   => $tokenId,
			'label'     => ($record['label'] ?? null),
			'grant'     => $grant,
			'expiresAt' => self::expiryOf(grant: $grant),
			'lastUsed'  => $this->services->passwords->lastUsed(tokenId: $tokenId),
		];
	}//end tokenOf()

	/**
	 * The expiry a stored grant names, or null when the grant is not readable.
	 *
	 * @param mixed $grant The stored grant
	 *
	 * @return mixed
	 */
	private static function expiryOf(mixed $grant): mixed {
		if (is_array($grant) === false) {
			return null;
		}

		return ($grant['expiresAt'] ?? null);
	}//end expiryOf()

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
	 * Write one administrative audit row; a failed write is logged, not raised.
	 *
	 * @param string               $action  The action.
	 * @param array<string, mixed> $changed What was done.
	 *
	 * @return void
	 */
	private function audit(string $action, array $changed): void {
		$row = $this->auditEntry(action: $action, changed: $changed);
		try {
			(new AuditEntryRecorder(trail: $this->services->platform->trail, logger: $this->services->platform->logger))->record(
				entries: [$row],
				failure: '[MachineCredentialsController] Could not record a machine credential change; the change itself was made'
			);
		} catch (Throwable $unexpected) {
			$this->services->platform->logger->error(message: $unexpected->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
		}
	}//end audit()

	/**
	 * The audit row of a machine credential change, by the signed-in user.
	 *
	 * @param string               $action  The audited action
	 * @param array<string, mixed> $changed What changed
	 *
	 * @return AuditEntry
	 */
	private function auditEntry(string $action, array $changed): AuditEntry {
		$user = $this->userSession->getUser();

		return new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
			actor: new AuditActor(user: (string)$user?->getUID(), userName: (string)$user?->getDisplayName()),
		);
	}//end auditEntry()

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
