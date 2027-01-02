<?php

/**
 * Decides whether a principal may act as another user, right now.
 *
 * The single place that answers the question `or-delegated-identity` left open.
 * Everything else about delegation — requesting consent, answering it, expiring
 * it — feeds this method, and this method is what work is refused by.
 *
 * THREE PROPERTIES THAT MATTER MORE THAN THE CODE
 *
 * **Self is not delegation.** A principal acting as themselves short-circuits
 * before the store is touched. This keeps the common case free and keeps the
 * store answerable: one that recorded every self-action could not answer "who can
 * act as the mayor?" without first filtering out the noise, which is the only
 * question it exists for.
 *
 * **The clock is an argument.** Liveness is decided against a `$now` the caller
 * supplies, never against `new DateTime()` read in here. A grant that expired one
 * second ago and one that has not are the case that must not be decided by
 * whichever machine happens to ask, and a method that reads the clock internally
 * cannot be tested at that boundary at all.
 *
 * **A refusal says WHICH.** Denied, expired, revoked and never-granted are four
 * different facts, and a caller that can only report "no" cannot tell a user
 * whether to ask again, wait, or give up. Collapsing them is how a consent system
 * becomes a retry loop.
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

use DateTime;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a delegation to a verdict, with a reason.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DelegationVerdict is a value object with
 *   NAMED CONSTRUCTORS, and that is deliberate: its constructor is private so a
 *   verdict can never be built with `permitted` and `reason` disagreeing. A
 *   verdict reading `permitted: true, reason: denied` would be believed by
 *   whichever field the caller happened to read, and this is the one place in the
 *   app where that class of confusion decides access. Injecting a factory to
 *   satisfy the rule would add a collaborator whose only job is to call the
 *   constructor this pattern exists to hide.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class DelegationResolver {

	/**
	 * Constructor.
	 *
	 * @param DelegationGrantMapperInterface $grants   Finds candidate grants.
	 * @param LoggerInterface                $logger   Records a store that cannot be read.
	 * @param StandingGrantConditions|null   $standing Re-checks a standing grant at use; null means no standing grant is live.
	 */
	public function __construct(
		private readonly DelegationGrantMapperInterface $grants,
		private readonly LoggerInterface $logger,
		private readonly ?StandingGrantConditions $standing = null,
	) {
	}//end __construct()

	/**
	 * May the request's principal act as its `actingAs` at its moment, for its scope?
	 *
	 * @param DelegationRequest $request Who would act as whom, for what scope, at which moment.
	 *
	 * @return DelegationVerdict The verdict, carrying its reason.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function resolve(DelegationRequest $request): DelegationVerdict {
		$trimmed = $this->trimmed(request: $request);
		if ($trimmed->principal === '' || $trimmed->actingAs === '') {
			return DelegationVerdict::refused(
				reason: DelegationVerdict::REASON_UNNAMED,
				detail: 'A delegation needs both a principal and an identity to act as.'
			);
		}

		// Self short-circuits BEFORE the store. See the class docblock.
		if ($trimmed->principal === $trimmed->actingAs) {
			return DelegationVerdict::self();
		}

		return $this->resolveFromStore(request: $trimmed);
	}//end resolve()

	/**
	 * The request with both parties trimmed.
	 *
	 * @param DelegationRequest $request The request as asked.
	 *
	 * @return DelegationRequest The same request, its parties trimmed.
	 */
	private function trimmed(DelegationRequest $request): DelegationRequest {
		return new DelegationRequest(
			principal: trim($request->principal),
			actingAs: trim($request->actingAs),
			scope: $request->scope,
			now: $request->now
		);
	}//end trimmed()

	/**
	 * Judge a named, non-self request against the grants the store holds for it.
	 *
	 * @param DelegationRequest $request The trimmed request.
	 *
	 * @return DelegationVerdict The verdict.
	 */
	private function resolveFromStore(DelegationRequest $request): DelegationVerdict {
		$candidates = $this->findCandidates(request: $request);
		if ($candidates === null) {
			return DelegationVerdict::refused(
				reason: DelegationVerdict::REASON_UNREADABLE,
				detail: 'The delegation store could not be read, so the delegation is refused.'
			);
		}

		if ($candidates === []) {
			return $this->noGrant(request: $request);
		}

		return $this->judge(candidates: $candidates, request: $request);
	}//end resolveFromStore()

	/**
	 * The refusal for parties between whom the store holds no grant at all.
	 *
	 * @param DelegationRequest $request The trimmed request.
	 *
	 * @return DelegationVerdict The refusal.
	 */
	private function noGrant(DelegationRequest $request): DelegationVerdict {
		return DelegationVerdict::refused(
			reason: DelegationVerdict::REASON_NONE,
			detail: sprintf('"%s" holds no grant to act as "%s".', $request->principal, $request->actingAs)
		);
	}//end noGrant()

	/**
	 * The grants stored between the request's parties, or null when the store cannot be read.
	 *
	 * @param DelegationRequest $request The trimmed request.
	 *
	 * @return array<int, DelegationGrant>|null The candidates, or null.
	 */
	private function findCandidates(DelegationRequest $request): ?array {
		try {
			return $this->grants->findFor(principal: $request->principal, actingAs: $request->actingAs);
		} catch (Throwable $e) {
			// 🔴 Fail CLOSED. A store that cannot be read is not a store that
			// says yes. The alternative — treating an unreadable grant table as
			// "no restriction" — is the exact fail-open shape this subsystem has
			// already been bitten by twice (a never-injected logger, a
			// never-injected organisation service), and it fails silently.
			$this->logger->error(
				message: '[DelegationResolver] Could not read the grant store; refusing: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'principal' => $request->principal, 'actingAs' => $request->actingAs]
			);

			return null;
		}//end try
	}//end findCandidates()

	/**
	 * Pick the verdict the candidate set warrants.
	 *
	 * A live grant wins outright. Absent one, the reported reason is the NEAREST
	 * MISS rather than a generic no — a revoked grant and a denied request send
	 * the requester to different places, and "you had one and it was withdrawn"
	 * is a different conversation from "you asked and were told no".
	 *
	 * @param array<int, DelegationGrant> $candidates The candidate grants.
	 * @param DelegationRequest           $request    The trimmed request: its parties, moment and scope.
	 *
	 * @return DelegationVerdict The verdict.
	 */
	private function judge(array $candidates, DelegationRequest $request): DelegationVerdict {
		$nearest = DelegationVerdict::REASON_NONE;

		foreach ($candidates as $grant) {
			if ($this->isLive(grant: $grant, request: $request) === true && $this->covers(grant: $grant, scope: $request->scope) === true) {
				return DelegationVerdict::granted($grant);
			}

			$nearest = $this->nearer(current: $nearest, candidate: $this->missReason(grant: $grant, request: $request));
		}

		return DelegationVerdict::refused(
			reason: $nearest,
			detail: sprintf('"%s" holds no live grant to act as "%s".', $request->principal, $request->actingAs)
		);
	}//end judge()

	/**
	 * Whether the grant permits anything at the request's moment, its standing conditions included.
	 *
	 * 🔴 A grant with no expiry is live only while the facts it was given on
	 * still hold: its principal an administrator, its acted-as account a service
	 * account. Without the conditions wired, such a grant is never live.
	 *
	 * @param DelegationGrant   $grant   The grant.
	 * @param DelegationRequest $request The request: its moment.
	 *
	 * @return boolean Whether it is live.
	 */
	private function isLive(DelegationGrant $grant, DelegationRequest $request): bool {
		if ($grant->isLiveAt($request->now) === false) {
			return false;
		}

		if ($grant->getExpiresAt() !== null) {
			return true;
		}

		return $this->standing?->hold($grant) === true;
	}//end isLive()

	/**
	 * Why this particular grant did not permit the work.
	 *
	 * @param DelegationGrant   $grant   The grant.
	 * @param DelegationRequest $request The request: its moment and the scope needed.
	 *
	 * @return string One of DelegationVerdict's reason constants.
	 */
	private function missReason(DelegationGrant $grant, DelegationRequest $request): string {
		$statusReason = $this->statusMissReason(grant: $grant, now: $request->now);
		if ($statusReason !== null) {
			return $statusReason;
		}

		if ($grant->isLiveAt($request->now) === true && $this->isLive(grant: $grant, request: $request) === false) {
			return DelegationVerdict::REASON_EXPIRED;
		}

		if ($grant->isLiveAt($request->now) === true && $this->covers(grant: $grant, scope: $request->scope) === false) {
			return DelegationVerdict::REASON_OUT_OF_SCOPE;
		}

		return DelegationVerdict::REASON_NONE;
	}//end missReason()

	/**
	 * The miss reason a grant's own status gives, or null when its status does not explain the miss.
	 *
	 * @param DelegationGrant $grant The grant.
	 * @param DateTime        $now   The moment judged at.
	 *
	 * @return string|null One of DelegationVerdict's reason constants, or null.
	 */
	private function statusMissReason(DelegationGrant $grant, DateTime $now): string|null {
		if ($grant->getStatus() === DelegationGrant::STATUS_DENIED) {
			return DelegationVerdict::REASON_DENIED;
		}

		if (self::isRevoked(grant: $grant) === true) {
			return DelegationVerdict::REASON_REVOKED;
		}

		if (self::isExpired(grant: $grant, now: $now) === true) {
			return DelegationVerdict::REASON_EXPIRED;
		}

		if ($this->awaitsAnswer(grant: $grant) === true) {
			return DelegationVerdict::REASON_PENDING;
		}

		return null;
	}//end statusMissReason()

	/**
	 * Whether a grant is revoked: by its status or by a revocation time.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private static function isRevoked(DelegationGrant $grant): bool {
		return $grant->getStatus() === DelegationGrant::STATUS_REVOKED || $grant->getRevokedAt() !== null;
	}//end isRevoked()

	/**
	 * Whether a granted grant is no longer live at the moment given.
	 *
	 * @param DelegationGrant $grant The grant.
	 * @param DateTime        $now   The moment of the check.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private static function isExpired(DelegationGrant $grant, DateTime $now): bool {
		return $grant->getStatus() === DelegationGrant::STATUS_GRANTED && $grant->isLiveAt($now) === false;
	}//end isExpired()

	/**
	 * Whether the grant is a request still waiting for its answer.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return boolean Whether it is requested or pending.
	 */
	private function awaitsAnswer(DelegationGrant $grant): bool {
		return in_array(
			$grant->getStatus(),
			[DelegationGrant::STATUS_REQUESTED, DelegationGrant::STATUS_PENDING],
			true
		);
	}//end awaitsAnswer()

	/**
	 * The more informative of two miss reasons.
	 *
	 * Ordered by what the requester can DO about it. "Someone said no" and "you
	 * are waiting on an answer" are actionable; "there is nothing" is not, so a
	 * specific reason always displaces the generic one.
	 *
	 * @param string $current   The reason so far.
	 * @param string $candidate The reason from this grant.
	 *
	 * @return string The reason to keep.
	 */
	private function nearer(string $current, string $candidate): string {
		$rank = [
			DelegationVerdict::REASON_NONE => 0,
			DelegationVerdict::REASON_OUT_OF_SCOPE => 1,
			DelegationVerdict::REASON_EXPIRED => 2,
			DelegationVerdict::REASON_REVOKED => 3,
			DelegationVerdict::REASON_PENDING => 4,
			DelegationVerdict::REASON_DENIED => 5,
		];

		if (($rank[$candidate] ?? 0) > ($rank[$current] ?? 0)) {
			return $candidate;
		}

		return $current;
	}//end nearer()

	/**
	 * Whether a grant's scope covers what the work needs.
	 *
	 * An EMPTY REQUESTED scope means "nothing in particular was asked for" and is
	 * covered by any live grant. An empty GRANT scope is deliberately NOT treated
	 * as unlimited: a grant that names no scope permits only the unscoped case, so
	 * that a record created without thinking about scope cannot silently become
	 * the broadest one in the store.
	 *
	 * @param DelegationGrant $grant The grant.
	 * @param array           $scope The scope needed.
	 *
	 * @return boolean Whether it covers.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function covers(DelegationGrant $grant, array $scope): bool {
		if ($scope === []) {
			return true;
		}

		$granted = ($grant->getScope() ?? []);
		if ($granted === []) {
			return false;
		}

		return $this->coversEachKey(granted: $granted, scope: $scope);
	}//end covers()

	/**
	 * Whether a non-empty granted scope covers every key the work needs.
	 *
	 * @param array $granted The grant's scope.
	 * @param array $scope   The scope needed.
	 *
	 * @return boolean Whether every needed key is granted and covered.
	 */
	private function coversEachKey(array $granted, array $scope): bool {
		foreach ($scope as $key => $needed) {
			if (array_key_exists($key, $granted) === false
				|| $this->coversValue(granted: $granted[$key], needed: $needed) === false
			) {
				return false;
			}
		}

		return true;
	}//end coversEachKey()

	/**
	 * Whether one granted scope value covers the value the work needs.
	 *
	 * Two lists cover when every needed member is granted; anything else must match exactly.
	 *
	 * @param mixed $granted The granted value for a scope key.
	 * @param mixed $needed  The needed value for that key.
	 *
	 * @return boolean Whether it covers.
	 */
	private function coversValue(mixed $granted, mixed $needed): bool {
		if (is_array($needed) === true && is_array($granted) === true) {
			return array_diff($needed, $granted) === [];
		}

		return $granted === $needed;
	}//end coversValue()
}//end class
