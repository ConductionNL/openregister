<?php

/**
 * The consent surface — where a person sees and answers "may X act as you?".
 *
 * WHY THIS HAS TO EXIST AS A SURFACE
 *
 * A grant store with no way to answer is a store that only ever says no. Every
 * refusal `DelegationService` issues reports whether asking is the sensible next
 * step, and until a person can actually be asked, that reason is advice nobody
 * can take. So this controller is not the "UI half" of the feature — it is the
 * half that makes the refusals recoverable.
 *
 * THE AUTHORIZATION RULE, IN ONE SENTENCE
 *
 * A person answers over THEMSELVES; an administrator answers over anyone. The
 * requester is neither, and the check that enforces that lives in
 * {@see DelegationConsentService::answer()} rather than here, so it cannot be
 * bypassed by a second caller arriving through some other path later.
 *
 * 🔴 WHAT THIS ENDPOINT WILL NOT DO
 *
 * It will not let a caller name the principal. `principal` is always the session
 * user: an endpoint that accepted it would let anyone raise a request in
 * somebody else's name, and the resulting prompt would ask a real person to
 * permit a delegation to a party who never asked for it — which they would
 * reasonably read as that party asking.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\DelegationControllerServices;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Delegation\ConsentRequest;
use OCA\OpenRegister\Service\Delegation\DelegationConsentServiceInterface;
use OCA\OpenRegister\Service\Delegation\DelegationNotifierInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * REST surface for requesting, answering and revoking delegations.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The collaborators are the
 *   store, the lifecycle, the notifier and the identity services the
 *   authorization rule is expressed in. Each is used once; none is optional.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Ten, and every one of them is
 *   part of an authorization decision this class is not allowed to guess at:
 *   who is calling (session), whether the target exists (user manager), whether
 *   the caller outranks the boundary (group manager), where the boundary is
 *   (organisations), and what to say when the boundary cannot be read (logger).
 *   Bundling them behind a "context" object would hide exactly the list a
 *   reviewer needs to see to check the rule.
 */
class DelegationController extends Controller {

	/**
	 * Reads the grant store.
	 *
	 * @var DelegationGrantMapperInterface
	 */
	private readonly DelegationGrantMapperInterface $grants;

	/**
	 * Owns the lifecycle and its rules.
	 *
	 * @var DelegationConsentServiceInterface
	 */
	private readonly DelegationConsentServiceInterface $consent;

	/**
	 * Tells a person they were asked.
	 *
	 * @var DelegationNotifierInterface
	 */
	private readonly DelegationNotifierInterface $notifier;

	/**
	 * Names the caller.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Proves the acted-as account exists.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Distinguishes an administrator.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Bounds who a caller may ask.
	 *
	 * @var OrganisationServiceInterface
	 */
	private readonly OrganisationServiceInterface $organisations;

	/**
	 * Records a tenancy that cannot be read.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request      The request.
	 * @param DelegationControllerServices $services The delegation controller services.
	 */
	public function __construct(
		IRequest $request,
		DelegationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->grants = $services->mappers->grants;
		$this->consent = $services->domain->consent;
		$this->notifier = $services->domain->notifier;
		$this->userSession = $services->session->userSession;
		$this->userManager = $services->platform->userManager;
		$this->groupManager = $services->session->groupManager;
		$this->organisations = $services->domain->organisations;
		$this->logger = $services->session->logger;

	}//end __construct()

	/**
	 * Everything about the caller's delegations, from both sides.
	 *
	 * Both sides in one response, deliberately. "Who may act as me" and "who may
	 * I act as" are the two halves of the same question, and a person auditing
	 * their own account needs the first while a person recovering from a refusal
	 * needs the second — splitting them into two endpoints means whichever one a
	 * UI forgets to call is the half nobody ever looks at.
	 *
	 * @return JSONResponse The caller's delegations.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 *
	 * @no-admin-idor-exempt Session-scoped: the three lists are the session user's own grants; actingAs another user goes through
	 *   grantsOverUser(), which refuses 403 unless the caller is an administrator.
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$caller = $this->callerUid();
		if ($caller === null) {
			return $this->notSignedIn();
		}

		$overUser = $this->actingAsParam();
		if ($overUser !== '' && $overUser !== $caller) {
			return $this->grantsOverUser(caller: $caller, actingAs: $overUser);
		}

		return $this->ownGrants(caller: $caller);
	}//end index()

	/**
	 * The caller's own three lists: awaiting their answer, over them, held by them.
	 *
	 * @param string $caller The signed-in user.
	 *
	 * @return JSONResponse
	 */
	private function ownGrants(string $caller): JSONResponse {
		return new JSONResponse(
			[
				'awaitingMyAnswer' => $this->describeAll(grants: $this->grants->findAwaitingAnswerBy(actingAs: $caller)),
				'overMe' => $this->describeAll(grants: $this->grants->findGrantsOver(actingAs: $caller)),
				'heldByMe' => $this->describeAll(grants: $this->grants->findHeldBy(principal: $caller)),
			]
		);
	}//end ownGrants()

	/**
	 * Every grant over one user, for an administrator auditing who may act as them.
	 *
	 * Only an administrator may ask about somebody else; anyone else gets 403.
	 *
	 * @param string $caller   The signed-in user.
	 * @param string $actingAs The user whose grants are listed.
	 *
	 * @return JSONResponse The grants over that user.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md#requirement-a-grant-must-be-recorded-with-its-provenance-and-reason
	 */
	private function grantsOverUser(string $caller, string $actingAs): JSONResponse {
		if ($this->isAdmin(uid: $caller) === false) {
			return new JSONResponse(
				['error' => 'Only an administrator may list the grants over another user.'],
				Http::STATUS_FORBIDDEN
			);
		}

		return new JSONResponse(
			[
				'actingAs' => $actingAs,
				'overUser' => $this->describeAll(grants: $this->grants->findGrantsOver(actingAs: $actingAs)),
			]
		);
	}//end grantsOverUser()

	/**
	 * Ask a person to let you act as them.
	 *
	 * The principal is the SESSION USER and is never read from the body — see the
	 * class docblock.
	 *
	 * @return JSONResponse The created or reused request.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[NoAdminRequired]
	public function request(): JSONResponse {
		$caller = $this->callerUid();
		if ($caller === null) {
			return $this->notSignedIn();
		}

		$actingAs = $this->actingAsParam();

		if ($this->mayRequestOver(caller: $caller, actingAs: $actingAs) === false) {
			// ONE response for two different facts, deliberately. See
			// mayRequestOver() — telling them apart is what makes this endpoint a
			// user-existence oracle.
			return new JSONResponse(
				['error' => sprintf('"%s" resolves to no account you may ask.', $actingAs)],
				Http::STATUS_NOT_FOUND
			);
		}

		return $this->askOrGrant(caller: $caller, actingAs: $actingAs);
	}//end request()

	/**
	 * Store a consent request, or, when the body says `standing: true`, give a standing grant.
	 *
	 * @param string $caller   The signed-in user.
	 * @param string $actingAs The identity asked for.
	 *
	 * @return JSONResponse The request, the grant, or the refusal.
	 */
	private function askOrGrant(string $caller, string $actingAs): JSONResponse {
		if (($this->request->getParams()['standing'] ?? false) === true) {
			return $this->standingGrant(caller: $caller, actingAs: $actingAs);
		}

		return $this->storedRequest(caller: $caller, actingAs: $actingAs);
	}//end askOrGrant()

	/**
	 * Give a standing grant over a service account, as the signed-in administrator.
	 *
	 * The principal is the session user, as on every other path; the service
	 * decides whether the caller is an administrator and the identity a service
	 * account, and refuses with 403 otherwise.
	 *
	 * @param string $caller   The signed-in administrator, who also becomes the principal.
	 * @param string $actingAs The service account.
	 *
	 * @return JSONResponse The stored grant, or the refusal.
	 *
	 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
	 */
	private function standingGrant(string $caller, string $actingAs): JSONResponse {
		$body = $this->request->getParams();
		$ask  = new ConsentRequest(principal: $caller, actingAs: $actingAs, scope: (array)($body['scope'] ?? []), reason: (string)($body['reason'] ?? ''));

		try {
			$grant = $this->consent->grantStanding(ask: $ask, caller: $this->consent->caller(uid: $caller, isAdmin: $this->isAdmin(uid: $caller)));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		$this->auditStanding(event: 'created', grant: $grant);

		return new JSONResponse($this->consent->describe($grant), Http::STATUS_CREATED);
	}//end standingGrant()

	/**
	 * Write a standing grant's creation or withdrawal to the audit log.
	 *
	 * The signed-in user is the one who did it.
	 *
	 * @param string          $event What happened: created or revoked.
	 * @param DelegationGrant $grant The standing grant.
	 *
	 * @return void
	 */
	private function auditStanding(string $event, DelegationGrant $grant): void {
		$this->logger->info(
			message: '[DelegationController] Standing grant ' . $event,
			context: [
				'grant' => $grant->getUuid(),
				'principal' => $grant->getPrincipal(),
				'actingAs' => $grant->getActingAs(),
				'grantedBy' => $grant->getGrantedBy(),
				'by' => (string)$this->callerUid(),
			]
		);
	}//end auditStanding()

	/**
	 * Store the delegation request with the body's scope and reason, then notify.
	 *
	 * Notify AFTER the store. Calling this unconditionally is safe because the
	 * notification is keyed on the GRANT's uuid, and the consent service reuses
	 * an outstanding request rather than creating a second one — so N blocked
	 * units of work asking again produce one notification that gets replaced in
	 * place, not N prompts. Deduping at this call site instead would leave every
	 * other future caller free to reintroduce the storm.
	 *
	 * @param string $caller   The signed-in principal
	 * @param string $actingAs The account the caller may ask
	 *
	 * @return JSONResponse 201 with the request, or 400 for a meaningless one
	 */
	private function storedRequest(string $caller, string $actingAs): JSONResponse {
		try {
			$grant = $this->askConsent(caller: $caller, actingAs: $actingAs);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$this->notifier->requested(grant: $grant);

		return new JSONResponse($this->consent->describe($grant), Http::STATUS_CREATED);
	}//end storedRequest()

	/**
	 * Store the request with the scope and reason from the body.
	 *
	 * @param string $caller   The principal asking.
	 * @param string $actingAs The user to act as.
	 *
	 * @return DelegationGrant The stored request.
	 *
	 * @throws InvalidArgumentException When the scope or reason is not accepted.
	 */
	private function askConsent(string $caller, string $actingAs): DelegationGrant {
		$body = $this->request->getParams();

		return $this->consent->request(
			principal: $caller,
			actingAs: $actingAs,
			scope: (array)($body['scope'] ?? []),
			reason: (string)($body['reason'] ?? '')
		);
	}//end askConsent()

	/**
	 * Allow or deny a request to act as you.
	 *
	 * @param string $uuid The grant's uuid.
	 *
	 * @return JSONResponse The answered grant.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[NoAdminRequired]
	public function answer(string $uuid): JSONResponse {
		$grant = $this->grantFor(uuid: $uuid, missing: 'No such delegation request.');
		if ($grant instanceof JSONResponse) {
			return $grant;
		}

		$allow = (bool)($this->request->getParams()['allow'] ?? false);

		return $this->settled(
			act: fn (mixed $caller): DelegationGrant => $this->consent->answer(grant: $grant, caller: $caller, allow: $allow)
		);
	}//end answer()

	/**
	 * Withdraw a delegation you previously allowed.
	 *
	 * @param string $uuid The grant's uuid.
	 *
	 * @return JSONResponse The revoked grant.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[NoAdminRequired]
	public function revoke(string $uuid): JSONResponse {
		$grant = $this->grantFor(uuid: $uuid, missing: 'No such delegation.');
		if ($grant instanceof JSONResponse) {
			return $grant;
		}

		$standing = ($grant->getStatus() === DelegationGrant::STATUS_GRANTED && $grant->getExpiresAt() === null);
		$response = $this->settled(
			act: fn (mixed $caller): DelegationGrant => $this->consent->revoke(grant: $grant, caller: $caller)
		);
		if ($standing === true && $response->getStatus() === Http::STATUS_OK) {
			$this->auditStanding(event: 'revoked', grant: $grant);
		}

		return $response;
	}//end revoke()

	/**
	 * The grant a signed-in caller names, or the 401/404 answer when there is none.
	 *
	 * @param string $uuid    The grant's uuid.
	 * @param string $missing The error when no grant has that uuid.
	 *
	 * @return DelegationGrant|JSONResponse
	 */
	private function grantFor(string $uuid, string $missing): DelegationGrant|JSONResponse {
		if ($this->callerUid() === null) {
			return $this->notSignedIn();
		}

		$grant = $this->load(uuid: $uuid);
		if ($grant === null) {
			return new JSONResponse(['error' => $missing], Http::STATUS_NOT_FOUND);
		}

		return $grant;
	}//end grantFor()

	/**
	 * Run one consent step (answer or revoke) as the caller and tell the grant's parties.
	 *
	 * @param callable $act (caller context): DelegationGrant, the consent step.
	 *
	 * @return JSONResponse
	 */
	private function settled(callable $act): JSONResponse {
		$caller = (string)$this->callerUid();

		try {
			$settled = $act($this->consent->caller(uid: $caller, isAdmin: $this->isAdmin(uid: $caller)));
		} catch (InvalidArgumentException $e) {
			// 403, not 400. Being told "you may not answer this" is an
			// authorization outcome, and reporting it as a malformed request
			// sends the reader to their payload.
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		$this->notifier->answered(grant: $settled);

		return new JSONResponse($this->consent->describe($settled));
	}//end settled()

	/**
	 * May `$caller` raise a consent request naming `$actingAs`?
	 *
	 * TWO CHECKS, ONE ANSWER, and the collapsing is the security property.
	 *
	 * The account must EXIST — a pending request naming nobody can never be
	 * answered, so it would sit in the store until it expired while its requester
	 * waited for a prompt no account could receive.
	 *
	 * 🔴 And it must be someone the caller can already see. Without that, any
	 * authenticated user could POST a uid and read the status code as an answer:
	 * 201 for a real account, 404 for an invented one. That is a USER-EXISTENCE
	 * ORACLE, and it would be a new one — Nextcloud governs enumeration through
	 * its own sharing settings, and an endpoint that answers around them has
	 * removed a control rather than added a feature.
	 *
	 * So both failures return the same 404. A requester learns "not someone you
	 * may ask", which is all they need and all they are entitled to; the
	 * difference between "no such person" and "not in your organisation" is
	 * exactly the difference an oracle is built out of.
	 *
	 * ORGANISATION is the boundary because it is the fleet's tenancy unit — the
	 * same one that scopes every register, schema and run. A delegation that
	 * crossed it would let one tenant's user request rights inside another's.
	 * An administrator is exempt: answering across tenants is what they are for.
	 *
	 * @param string $caller   The uid raising the request.
	 * @param string $actingAs The uid it names.
	 *
	 * @return boolean Whether the request may be raised.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function mayRequestOver(string $caller, string $actingAs): bool {
		if ($actingAs === '' || $this->userManager->get($actingAs) === null) {
			return false;
		}

		if ($this->isAdmin(uid: $caller) === true) {
			return true;
		}

		return $this->sharesAnOrganisation(caller: $caller, actingAs: $actingAs);
	}//end mayRequestOver()

	/**
	 * Whether the account is a member of one of the caller's organisations.
	 *
	 * @param string $caller   The signed-in principal
	 * @param string $actingAs An existing account
	 *
	 * @return bool True when an organisation of the caller lists the account; false when the tenancy is unreadable
	 */
	private function sharesAnOrganisation(string $caller, string $actingAs): bool {
		foreach ($this->callerOrganisations(caller: $caller) as $organisation) {
			if (in_array($actingAs, (array)($organisation->getUsers() ?? []), true) === true) {
				return true;
			}
		}

		return false;
	}//end sharesAnOrganisation()

	/**
	 * The caller's organisations; none when they cannot be read.
	 *
	 * @param string $caller The signed-in user, for the log line.
	 *
	 * @return array<mixed>
	 */
	private function callerOrganisations(string $caller): array {
		try {
			return $this->organisations->getUserOrganisations();
		} catch (Throwable $e) {
			// Fail CLOSED. An unreadable tenancy is not "no restriction" — that
			// is the fail-open shape this subsystem has already been bitten by,
			// and here it would re-open the enumeration surface wholesale.
			$this->logger->error(
				message: '[DelegationController] Could not read the caller\'s organisations; refusing: '
					. $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'caller' => $caller]
			);

			return [];
		}
	}//end callerOrganisations()

	/**
	 * The 401 answer for a request without a session.
	 *
	 * @return JSONResponse
	 */
	private function notSignedIn(): JSONResponse {
		return new JSONResponse(['error' => 'Not signed in.'], Http::STATUS_UNAUTHORIZED);
	}//end notSignedIn()

	/**
	 * The trimmed `actingAs` request parameter, '' when absent.
	 *
	 * @return string
	 */
	private function actingAsParam(): string {
		return trim((string)($this->request->getParams()['actingAs'] ?? ''));
	}//end actingAsParam()

	/**
	 * The caller's uid, or null when there is no session.
	 *
	 * @return string|null The uid.
	 */
	private function callerUid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end callerUid()

	/**
	 * Whether a uid is an administrator.
	 *
	 * @param string $uid The uid.
	 *
	 * @return boolean Whether they are an admin.
	 */
	private function isAdmin(string $uid): bool {
		return $this->groupManager->isAdmin($uid);
	}//end isAdmin()

	/**
	 * Load a grant by uuid, or null when it does not exist.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return DelegationGrant|null The grant.
	 */
	private function load(string $uuid): ?DelegationGrant {
		try {
			return $this->grants->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end load()

	/**
	 * Render a list of grants through the same describe() every prompt uses.
	 *
	 * 🔴 Through `describe()`, never by serialising the entity. `describe()` is
	 * where the requester's stated reason is kept in its own attributed field and
	 * out of the sentence the system speaks in its own voice. A list endpoint
	 * that dumped the entity would hand a UI the raw string to render wherever it
	 * liked, and the separation would hold in the notification and nowhere else.
	 *
	 * @param array<int, DelegationGrant> $grants The grants.
	 *
	 * @return array<int, array> The rendered grants.
	 */
	private function describeAll(array $grants): array {
		return array_values(
			array_map(fn (DelegationGrant $grant): array => $this->consent->describe($grant), $grants)
		);
	}//end describeAll()
}//end class
