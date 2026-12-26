<?php

/**
 * The grant on a signed-in user's own personal API tokens.
 *
 * A personal API token is a Nextcloud app password; this controller lets its
 * owner put a grant on it, read it back and take it off. Only the caller's own
 * tokens are addressed: the grant is stored in the caller's namespace and is
 * only ever read for a token from its owner's, so an id that is not yours
 * narrows nothing.
 *
 * 🔴 ONLY AN INTERACTIVE SIGN-IN MANAGES A GRANT. Replacing or removing a
 * grant can widen a token, so a request opened with a token (an app password,
 * or a Consumer's credential) is refused with 403: a narrowed token must not be
 * able to lift its own ceiling.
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
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantCeilingCheck;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewer;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantView;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices;
use OCA\OpenRegister\Controller\Support\PersonalTokenPasswordResolver;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantWriter;
use OCP\AppFramework\Controller;
use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * GET, PUT and DELETE /api/tokens/{tokenId}/grant; GET /api/tokens/grants,
 * POST /api/tokens/grants/resolve and POST /api/tokens/grants/preview for the
 * grant editor on the account page.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class PersonalTokenGrantsController extends Controller {

	/**
	 * Answers the grant preview.
	 *
	 * @var PersonalTokenGrantPreviewer
	 */
	private readonly PersonalTokenGrantPreviewer $previewer;

	/**
	 * Names an app password's token.
	 *
	 * @var PersonalTokenPasswordResolver
	 */
	private readonly PersonalTokenPasswordResolver $passwords;

	/**
	 * Describes a stored grant.
	 *
	 * @var PersonalTokenGrantView
	 */
	private readonly PersonalTokenGrantView $view;

	/**
	 * Checks and stores a grant.
	 *
	 * @var PersonalTokenGrantWriter
	 */
	private readonly PersonalTokenGrantWriter $writer;

	/**
	 * Refuses a grant beyond the issuer's own rights (REQ-RAH-002).
	 *
	 * @var PersonalTokenGrantCeilingCheck
	 */
	private readonly PersonalTokenGrantCeilingCheck $ceilingCheck;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request     The request.
	 * @param IUserSession                $userSession The calling user.
	 * @param PersonalTokenGrantsServices $services    Store, callers, issuing and previewing.
	 * @param TokenGrantCeiling|null      $ceiling     Refuses a grant beyond the issuer's own rights (REQ-RAH-002).
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly PersonalTokenGrantsServices $services,
		?TokenGrantCeiling $ceiling=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->view      = new PersonalTokenGrantView();
		$this->previewer = new PersonalTokenGrantPreviewer(request: $request, services: $services);
		$this->passwords = new PersonalTokenPasswordResolver(request: $request, services: $services);
		$this->ceilingCheck = new PersonalTokenGrantCeilingCheck(userSession: $userSession, ceiling: $ceiling);
		$this->writer       = new PersonalTokenGrantWriter(request: $request, services: $services);
	}//end __construct()

	/**
	 * The grant on one of the caller's tokens.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return JSONResponse `{tokenId, actorVia, grant, issuedBy, issuedAt, renewals}`; 404 when the token has none.
	 *
	 * @no-admin-idor-exempt the grant is read from the caller's own user namespace (uid from the session), so another account's token id finds nothing.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $tokenId): JSONResponse {
		$uid = $this->uid();
		if ($uid === null) {
			return self::refusal(status: Http::STATUS_UNAUTHORIZED, message: 'not-logged-in');
		}

		$record = $this->services->store->read(uid: $uid, tokenId: $tokenId);
		if ($record === null) {
			return self::refusal(status: Http::STATUS_NOT_FOUND, message: 'This token carries no grant');
		}

		return new JSONResponse(data: $this->view->describe(tokenId: $tokenId, record: $record));
	}//end show()

	/**
	 * Put a grant on one of the caller's tokens, or replace it.
	 *
	 * A changed end date is recorded as a renewal, with the actor and the new
	 * end date. A grant that cannot be issued is refused with 422 naming why.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return JSONResponse The stored record; 401, 403 or 422 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	#[NoAdminRequired]
	public function update(string $tokenId): JSONResponse {
		$uid = $this->uid();
		$refusal = ($this->changeRefusal(uid: $uid) ?? $this->writer->refusal());
		if ($refusal === null) {
			$refusal = $this->ceilingCheck->refusal(grant: (array) $this->writer->sentGrant());
		}

		if ($refusal !== null) {
			return $refusal;
		}

		return $this->writer->write(uid: (string) $uid, tokenId: $tokenId);
	}//end update()

	/**
	 * Refuse a change to a token grant without a signed-in user (401) or from a token (403).
	 *
	 * @param string|null $uid The calling user's uid.
	 *
	 * @return JSONResponse|null The refusal, or null when the change may go ahead (then $uid is set).
	 */
	private function changeRefusal(?string $uid): ?JSONResponse {
		if ($uid === null) {
			return self::refusal(status: Http::STATUS_UNAUTHORIZED, message: 'not-logged-in');
		}

		if ($this->isTokenCaller() === true) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: 'A token grant can only be changed from an interactive sign-in');
		}

		return null;
	}//end changeRefusal()

	/**
	 * Take the grant off one of the caller's tokens.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return JSONResponse `{tokenId, grant: null}`; 401 or 403 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	#[NoAdminRequired]
	public function destroy(string $tokenId): JSONResponse {
		$uid = $this->uid();
		$refusal = $this->changeRefusal(uid: $uid);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->services->store->remove(uid: (string) $uid, tokenId: $tokenId);

		return new JSONResponse(data: ['tokenId' => $tokenId, 'grant' => null]);
	}//end destroy()

	/**
	 * The caller's own tokens that carry a grant.
	 *
	 * @return JSONResponse `{results: [{tokenId, label, actorVia, grant, readable, issuedBy, issuedAt, renewals}]}`; 401 without a user.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$uid = $this->uid();
		if ($uid === null) {
			return self::refusal(status: Http::STATUS_UNAUTHORIZED, message: 'not-logged-in');
		}

		return new JSONResponse(data: ['results' => $this->describedGrants(uid: $uid)]);
	}//end index()

	/**
	 * The described records of every token of one user that carries a grant.
	 *
	 * @param string $uid The user.
	 *
	 * @return list<array<string, mixed>> The answers, in store order.
	 */
	private function describedGrants(string $uid): array {
		$results = [];
		foreach ($this->services->store->all() as $entry) {
			if ($entry['uid'] !== $uid) {
				continue;
			}

			$record = $this->services->store->read(uid: $uid, tokenId: $entry['tokenId']);
			if ($record !== null) {
				$results[] = $this->view->describe(tokenId: $entry['tokenId'], record: $record);
			}
		}

		return $results;
	}//end describedGrants()

	/**
	 * Name one of the caller's app passwords by the password itself.
	 *
	 * Nextcloud offers apps no list of a user's app passwords, so the editor
	 * asks the owner to paste the password once. It is resolved to the token
	 * id and name and never stored or returned. A password that is not a
	 * token, or is somebody else's, answers the same 404, so the endpoint
	 * cannot be used to probe other accounts' tokens.
	 *
	 * @return JSONResponse `{tokenId, name, grant}`; 401, 403, 404 or 422 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	#[NoAdminRequired]
	public function resolve(): JSONResponse {
		$uid = $this->uid();
		$refusal = $this->changeRefusal(uid: $uid);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->passwords->respond(uid: (string) $uid);
	}//end resolve()

	/**
	 * What a grant would let its token do on one object the caller can read.
	 *
	 * Per row verb the caller holds on the object, whether the token would hold
	 * it too, answered by the same permission check that enforces a request.
	 * Nothing is stored. An object the caller cannot read answers 404.
	 *
	 * @return JSONResponse `{verbs: [{verb, holder, token}], expired, empty}`; 401, 404 or 422 when refused.
	 *
	 * @no-admin-idor-exempt the object is read through the object access gate with the caller's own rights;
	 *   an unreadable one answers 404.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	#[NoAdminRequired]
	public function preview(): JSONResponse {
		if ($this->uid() === null) {
			return self::refusal(status: Http::STATUS_UNAUTHORIZED, message: 'not-logged-in');
		}

		return $this->previewer->respond();
	}//end preview()

	/**
	 * The calling user's uid.
	 *
	 * @return string|null The uid, or null without a signed-in user.
	 */
	private function uid(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end uid()

	/**
	 * Whether this request was opened with a token rather than an interactive sign-in.
	 *
	 * @return bool True for an app password or a bound Consumer.
	 */
	private function isTokenCaller(): bool {
		return $this->services->callers->binder->isTokenRequest() === true || $this->services->callers->source->isBound() === true;
	}//end isTokenCaller()

	/**
	 * A refusal naming its reason.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The reason.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function refusal(int $status, string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
