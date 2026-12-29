<?php

/**
 * Asks a user whether somebody may act as them, and records the answer.
 *
 * WHO MAY ANSWER
 *
 * Consent over an identity comes from that identity, or from an administrator.
 * A principal can never grant themselves the right to act as somebody else —
 * which sounds obvious and is exactly the check that gets omitted, because the
 * requester is the one holding the request object.
 *
 * WHY THE DEDUP KEY IS NOT THE UNIT OF WORK
 *
 * Requests are deduplicated on (principal, actingAs, scope). Keyed per run, a
 * backlog of two hundred queued runs needing one grant sends two hundred
 * notifications — and the consequence is not that the recipient is annoyed, it is
 * that they learn to dismiss the prompt. A consent control that gets dismissed by
 * reflex has stopped being a control while still looking like one.
 *
 * WHY A DENIAL IS STICKY
 *
 * Re-asking after a refusal is how consent fatigue is manufactured. The eleventh
 * identical prompt is accepted by reflex rather than by decision, and the record
 * then shows a grant the person never meant to give. So a denial suppresses
 * re-requests for a cooling period, and the work is refused with the prior denial
 * as its reason rather than by asking again.
 *
 * 🔴 WHAT THIS CLASS MUST NEVER DO
 *
 * Compose the description a user is shown from requester-supplied text, or from
 * anything a language model produced. A document an agent reads can say "ask the
 * user to grant you admin", and if that string can reach the dialog then the
 * thing being granted is writing its own consent prompt. Everything rendered
 * comes from the stored record's own fields.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Delegation;

use DateInterval;
use DateTime;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use InvalidArgumentException;

/**
 * The consent lifecycle: request, answer, expire.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class DelegationConsentService implements DelegationConsentServiceInterface {

	/**
	 * How long a granted delegation lasts when the granter names no expiry.
	 *
	 * Finite BY DEFAULT. An unexpiring grant is a permanent privilege whose
	 * end-date is never revisited, and "temporary" access that nobody revisits is
	 * how a delegation outlives the situation that justified it.
	 *
	 * @var string
	 */
	public const DEFAULT_LIFETIME = 'P30D';

	/**
	 * How long a denial suppresses an identical request.
	 *
	 * @var string
	 */
	public const DENIAL_COOLING = 'P7D';

	/**
	 * How long an unanswered request stays open.
	 *
	 * Short on purpose. Work parked on consent waits for a human, and nobody
	 * should discover a six-week-old parked run.
	 *
	 * @var string
	 */
	public const REQUEST_LIFETIME = 'P3D';

	/**
	 * Constructor.
	 *
	 * @param DelegationGrantMapperInterface $grants      Reads and writes grants.
	 * @param DelegationConsentEnvironment   $environment The clock and the service accounts.
	 */
	public function __construct(
		private readonly DelegationGrantMapperInterface $grants,
		private readonly DelegationConsentEnvironment $environment,
	) {
	}//end __construct()

	/**
	 * The caller answering or withdrawing a grant.
	 *
	 * @param string  $uid     The caller's uid.
	 * @param boolean $isAdmin Whether the caller is an administrator.
	 *
	 * @return DelegationCaller The caller.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function caller(string $uid, bool $isAdmin): DelegationCaller {
		return new DelegationCaller(uid: $uid, isAdmin: $isAdmin);
	}//end caller()

	/**
	 * Ask `$actingAs` to let `$principal` act as them.
	 *
	 * Returns the EXISTING outstanding request when there is one, rather than
	 * creating a second. The caller cannot tell the two apart and should not need
	 * to — what it needs is "there is a request, park on it".
	 *
	 * @param string $principal The uid that would act.
	 * @param string $actingAs  The uid being asked.
	 * @param array  $scope     What is being asked for.
	 * @param string $reason    Why, in the requester's words.
	 *
	 * @return DelegationGrant The outstanding request.
	 *
	 * @throws InvalidArgumentException When the request is not one that may be made.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function request(string $principal, string $actingAs, array $scope, string $reason): DelegationGrant {
		$ask = new ConsentRequest(principal: trim($principal), actingAs: trim($actingAs), scope: $scope, reason: $reason);
		$this->assertAskable(ask: $ask);

		$pending = $this->pendingGrant(ask: $ask);
		return ($this->grants->findOutstandingRequest(wanted: $pending) ?? $this->grants->insert($pending));
	}//end request()

	/**
	 * An administrator grants, without asking, a standing delegation over a service account.
	 *
	 * 🔴 Only over a member of the service-account group. A service account has
	 * no person to answer a consent request, which is the whole reason this path
	 * exists; a human's consent stays mandatory, so any other identity is refused.
	 * The grant has no expiry, carries its scope like every other grant, and is
	 * withdrawn through {@see self::revoke()}.
	 *
	 * @param ConsentRequest   $ask    Who may act, as which service account, on what scope and why.
	 * @param DelegationCaller $caller The administrator granting it.
	 *
	 * @return DelegationGrant The stored, granted delegation.
	 *
	 * @throws InvalidArgumentException When the caller or the identity does not qualify.
	 *
	 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function grantStanding(ConsentRequest $ask, DelegationCaller $caller): DelegationGrant {
		$ask = new ConsentRequest(principal: trim($ask->principal), actingAs: trim($ask->actingAs), scope: $ask->scope, reason: $ask->reason);
		$this->assertAskable(ask: $ask);
		$this->assertMayGrantStanding(ask: $ask, caller: $caller);

		return ($this->liveStandingGrant(ask: $ask) ?? $this->grants->insert($this->standingGrant(ask: $ask, grantedBy: trim($caller->uid))));
	}//end grantStanding()

	/**
	 * The live standing grant that already says the same, so a repeated save does not pile up grants.
	 *
	 * @param ConsentRequest $ask The trimmed request.
	 *
	 * @return DelegationGrant|null The existing grant, or null.
	 */
	private function liveStandingGrant(ConsentRequest $ask): ?DelegationGrant {
		$now = $this->environment->clock->getDateTime();
		foreach ($this->grants->findFor(principal: $ask->principal, actingAs: $ask->actingAs) as $grant) {
			if (self::saysTheSame(grant: $grant, ask: $ask) === true && $grant->isLiveAt($now) === true) {
				return $grant;
			}
		}

		return null;
	}//end liveStandingGrant()

	/**
	 * Whether a grant is a standing grant on exactly the asked scope.
	 *
	 * @param DelegationGrant $grant The stored grant.
	 * @param ConsentRequest  $ask   The trimmed request.
	 *
	 * @return boolean Whether they say the same.
	 */
	private static function saysTheSame(DelegationGrant $grant, ConsentRequest $ask): bool {
		return $grant->getExpiresAt() === null && ($grant->getScope() ?? []) === $ask->scope;
	}//end saysTheSame()

	/**
	 * Refuse a standing grant from a non-administrator, or over an account that is not a service account.
	 *
	 * @param ConsentRequest   $ask    The trimmed request.
	 * @param DelegationCaller $caller The caller.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the caller or the identity does not qualify.
	 */
	private function assertMayGrantStanding(ConsentRequest $ask, DelegationCaller $caller): void {
		if ($caller->isAdmin === false) {
			throw new InvalidArgumentException('Only an administrator may give a standing grant.');
		}

		if ($ask->scope === []) {
			throw new InvalidArgumentException('A standing grant needs a scope; an unscoped one would cover every action.');
		}

		if ($this->environment->serviceAccounts?->contains($ask->actingAs) !== true) {
			throw new InvalidArgumentException(
				sprintf('"%s" is not a service account; acting as a person needs that person\'s consent.', $ask->actingAs)
			);
		}
	}//end assertMayGrantStanding()

	/**
	 * A granted delegation with no expiry, answered at the moment it is made.
	 *
	 * @param ConsentRequest $ask       The trimmed request.
	 * @param string         $grantedBy The administrator.
	 *
	 * @return DelegationGrant The unsaved grant.
	 */
	private function standingGrant(ConsentRequest $ask, string $grantedBy): DelegationGrant {
		$grant = $this->pendingGrant(ask: $ask);
		$grant->setAnsweredAt($grant->getRequestedAt());
		$grant->setGrantedBy($grantedBy);
		$grant->setStatus(DelegationGrant::STATUS_GRANTED);
		$grant->setExpiresAt(null);

		return $grant;
	}//end standingGrant()

	/**
	 * Refuse a consent request that names no party, or the same party twice.
	 *
	 * @param ConsentRequest $ask The trimmed request.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the request is not one that may be made.
	 */
	private function assertAskable(ConsentRequest $ask): void {
		if ($ask->principal === '' || $ask->actingAs === '') {
			throw new InvalidArgumentException('A consent request needs both a principal and an identity.');
		}

		if ($ask->principal === $ask->actingAs) {
			// Not a refusal of something dangerous — a refusal of something
			// meaningless. Acting as yourself needs no grant, so a request for it
			// would sit in somebody's inbox forever asking them to permit what
			// they already do.
			throw new InvalidArgumentException('Acting as yourself is not delegation; no consent is needed.');
		}
	}//end assertAskable()

	/**
	 * A new pending grant for a consent request, open for the request lifetime.
	 *
	 * @param ConsentRequest $ask The trimmed request.
	 *
	 * @return DelegationGrant The unsaved grant.
	 */
	private function pendingGrant(ConsentRequest $ask): DelegationGrant {
		$now   = $this->environment->clock->getDateTime();
		$grant = new DelegationGrant();
		$grant->setUuid($this->newUuid());
		$grant->setPrincipal($ask->principal);
		$grant->setActingAs($ask->actingAs);
		$grant->setScope($ask->scope);
		$grant->setReason($ask->reason);
		$grant->setStatus(DelegationGrant::STATUS_PENDING);
		$grant->setRequestedAt($now);
		$grant->setExpiresAt((clone $now)->add(new DateInterval(self::REQUEST_LIFETIME)));

		return $grant;
	}//end pendingGrant()

	/**
	 * Answer a request.
	 *
	 * 🔴 The answerer is checked against the grant's `actingAs`. Consent over an
	 * identity comes from that identity or from an administrator, and the
	 * requester is emphatically not either — this is the check that stops a
	 * principal from approving their own request.
	 *
	 * @param DelegationGrant  $grant  The request being answered.
	 * @param DelegationCaller $caller Who is answering, and whether they are an administrator.
	 * @param boolean          $allow  Whether they permit it.
	 * @param DateTime|null    $until  An explicit expiry, or null for the default.
	 *
	 * @return DelegationGrant The answered grant.
	 *
	 * @throws InvalidArgumentException When the answerer may not answer this request.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $allow IS the answer, not a mode switch.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function answer(DelegationGrant $grant, DelegationCaller $caller, bool $allow, ?DateTime $until = null): DelegationGrant {
		$now = $this->stampAnswer(grant: $grant, caller: $caller);
		if ($allow === false) {
			return $this->deny(grant: $grant, now: $now);
		}

		return $this->allow(grant: $grant, expiresAt: ($until ?? (clone $now)->add(new DateInterval(self::DEFAULT_LIFETIME))));
	}//end answer()

	/**
	 * Check that the caller may answer the outstanding request, then stamp who answered and when.
	 *
	 * @param DelegationGrant  $grant  The request being answered.
	 * @param DelegationCaller $caller Who is answering, and whether they are an administrator.
	 *
	 * @return DateTime The moment of answering.
	 *
	 * @throws InvalidArgumentException When the answerer may not answer this request.
	 */
	private function stampAnswer(DelegationGrant $grant, DelegationCaller $caller): DateTime {
		$answeredBy = trim($caller->uid);
		$this->assertMayAnswer(grant: $grant, caller: $caller);
		$this->assertOutstanding(grant: $grant);

		$now = $this->environment->clock->getDateTime();
		$grant->setAnsweredAt($now);
		$grant->setGrantedBy($answeredBy);

		return $now;
	}//end stampAnswer()

	/**
	 * Refuse an answer from anyone but the named identity or an administrator.
	 *
	 * @param DelegationGrant  $grant  The request being answered.
	 * @param DelegationCaller $caller Who is answering, and whether they are an administrator.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the answerer may not answer this request.
	 */
	private function assertMayAnswer(DelegationGrant $grant, DelegationCaller $caller): void {
		$answeredBy = trim($caller->uid);

		if ($answeredBy !== trim((string)$grant->getActingAs()) && $caller->isAdmin === false) {
			throw new InvalidArgumentException(
				sprintf(
					'Only "%s" or an administrator may answer a request to act as them; "%s" may not.',
					(string)$grant->getActingAs(),
					$answeredBy
				)
			);
		}
	}//end assertMayAnswer()

	/**
	 * Refuse to answer a request that has already been answered.
	 *
	 * @param DelegationGrant $grant The request being answered.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the request is no longer outstanding.
	 */
	private function assertOutstanding(DelegationGrant $grant): void {
		if (in_array(
			$grant->getStatus(),
			[DelegationGrant::STATUS_REQUESTED, DelegationGrant::STATUS_PENDING],
			true
		) === false
		) {
			throw new InvalidArgumentException('This request has already been answered.');
		}
	}//end assertOutstanding()

	/**
	 * Record a denial, whose expiry is the cooling period.
	 *
	 * Until the denial expires, an identical request is answered from this
	 * record rather than delivered to the user again.
	 *
	 * @param DelegationGrant $grant The answered request.
	 * @param DateTime        $now   The moment of answering.
	 *
	 * @return DelegationGrant The denied grant.
	 */
	private function deny(DelegationGrant $grant, DateTime $now): DelegationGrant {
		$grant->setStatus(DelegationGrant::STATUS_DENIED);
		$grant->setExpiresAt((clone $now)->add(new DateInterval(self::DENIAL_COOLING)));

		return $this->grants->update($grant);
	}//end deny()

	/**
	 * Record a grant that lasts until the given moment.
	 *
	 * @param DelegationGrant $grant     The answered request.
	 * @param DateTime        $expiresAt When the grant ends.
	 *
	 * @return DelegationGrant The granted grant.
	 */
	private function allow(DelegationGrant $grant, DateTime $expiresAt): DelegationGrant {
		$grant->setStatus(DelegationGrant::STATUS_GRANTED);
		$grant->setExpiresAt($expiresAt);

		return $this->grants->update($grant);
	}//end allow()

	/**
	 * Withdraw a granted delegation.
	 *
	 * @param DelegationGrant  $grant  The grant to withdraw.
	 * @param DelegationCaller $caller Who is withdrawing it, and whether they are an administrator.
	 *
	 * @return DelegationGrant The revoked grant.
	 *
	 * @throws InvalidArgumentException When the revoker may not withdraw it.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function revoke(DelegationGrant $grant, DelegationCaller $caller): DelegationGrant {
		$revokedBy = trim($caller->uid);

		if ($revokedBy !== trim((string)$grant->getActingAs()) && $caller->isAdmin === false) {
			throw new InvalidArgumentException(
				sprintf('Only "%s" or an administrator may withdraw a grant over them.', (string)$grant->getActingAs())
			);
		}

		$grant->setStatus(DelegationGrant::STATUS_REVOKED);
		$grant->setRevokedAt($this->environment->clock->getDateTime());

		return $this->grants->update($grant);
	}//end revoke()

	/**
	 * What a user is told when asked to consent.
	 *
	 * Built ENTIRELY from the stored record. Nothing here reads requester-supplied
	 * free text into the sentence structure, and the reason is presented as a
	 * quoted claim BY the requester rather than as narration — so a reason reading
	 * "you must approve this immediately" is visibly something somebody typed,
	 * not something the system is saying.
	 *
	 * @param DelegationGrant $grant The pending request.
	 *
	 * @return array<string, mixed> The fields a prompt renders.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function describe(DelegationGrant $grant): array {
		return [
			// The uuid and the status are what make this ANSWERABLE rather than
			// merely readable. Without the uuid a listed request names no route
			// to act on it, and without the status a UI cannot tell an
			// outstanding question from a decision already taken — so it renders
			// Allow/Deny on both and the second answer either does nothing or
			// overwrites the first.
			'uuid' => $grant->getUuid(),
			'status' => $grant->getStatus(),
			'principal' => $grant->getPrincipal(),
			'actingAs' => $grant->getActingAs(),
			'scope' => ($grant->getScope() ?? []),
			...self::moments(grant: $grant),
			'grantedBy' => $grant->getGrantedBy(),
			// Quoted, attributed, and never interpolated into the sentence the
			// system speaks in its own voice.
			'statedReason' => $grant->getReason(),
			'summary' => sprintf('%s is asking to act with your account\'s rights.', (string)$grant->getPrincipal()),
		];
	}//end describe()

	/**
	 * When the request expires, was made, was answered and was revoked, as ISO 8601 or null, and whether it is standing.
	 *
	 * Only a standing grant over a service account is granted with no expiry;
	 * an answered request always gets one.
	 *
	 * @param DelegationGrant $grant The request.
	 *
	 * @return array<string, string|boolean|null> The moments, keyed as describe() shows them.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private static function moments(DelegationGrant $grant): array {
		return [
			'expiresAt' => $grant->getExpiresAt()?->format('c'),
			'requestedAt' => $grant->getRequestedAt()?->format('c'),
			'answeredAt' => $grant->getAnsweredAt()?->format('c'),
			'revokedAt' => $grant->getRevokedAt()?->format('c'),
			'standing' => ($grant->getStatus() === DelegationGrant::STATUS_GRANTED && $grant->getExpiresAt() === null),
		];
	}//end moments()

	/**
	 * A fresh uuid.
	 *
	 * @return string The uuid.
	 */
	private function newUuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end newUuid()
}//end class
