<?php

/**
 * Guard 1 of the credential broker: whether the caller may use a credential at all.
 *
 * Moved out of CredentialBrokerService unchanged: an explicit share or an object grant
 * admits first, then the scope guard (organisation membership or personal ownership)
 * decides. A denial is logged with its real reason and thrown as a static
 * CredentialAccessDeniedException, exactly as the broker did.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IUser;

/**
 * Admits or denies the caller of one broker call (Guard 1), for the session user it was built with.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialAdmission {

	public const SCOPE_PERSONAL = 'personal';

	public const SCOPE_ORGANISATION = 'organisation';

	/**
	 * Constructor.
	 *
	 * @param CredentialLookup         $lookup Finds the credential objects, and logs the denials.
	 * @param CredentialShareAdmission $shares The share and object-grant admission (Guards 1c and 1d), with the
	 *                                         principals and the session user the guards see.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		private readonly CredentialLookup $lookup,
		private readonly CredentialShareAdmission $shares,
	) {
	}//end __construct()

	/**
	 * Guard 1 — load the credential and admit the caller per the credential's SCOPE.
	 *
	 * The owner guard is scope-dispatched (design D3), and the change is strictly
	 * ADDITIVE — the personal branch is byte-for-byte the pre-existing owner check:
	 *
	 *   - `personal` (or absent): admit only when the acting identity equals the
	 *     credential `owner`. The acting identity is the SESSION user whenever one
	 *     exists (unconditionally — a session caller cannot impersonate via
	 *     `actingUserId`); only a sessionless in-process caller may assert
	 *     `actingUserId` (design D-K); no identity at all denies as before.
	 *   - `organisation`: admit when a REAL session user is a member of the
	 *     credential's `organisation`, OR — for a SESSIONLESS trusted in-process
	 *     caller (openregister#450) — when the asserted `actingOrganisationId`
	 *     matches the credential's `organisation`. The `actingUserId` fallback is
	 *     never consulted for the organisation branch (org scope is deliberately
	 *     decoupled from any one user's membership, ADR-064 Rule 4).
	 *
	 * The `allowedApps`, provider allow-rule, and host-lock guards then run for
	 * BOTH scopes, unchanged, in {@see request()}.
	 *
	 * @param CredentialAdmissionRequest $ask The `credential` object UUID, the user asserted by sessionless in-process
	 *                                        callers (personal branch only) and the organisation they assert
	 *                                        (organisation branch only).
	 *
	 * @return ObjectEntity The admitted credential entity.
	 *
	 * @throws CredentialAccessDeniedException When missing, unauthenticated, or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function loadAdmittedCredential(CredentialAdmissionRequest $ask): ObjectEntity {
		$credential = $this->lookup->find(credentialId: $ask->credentialId, multitenancy: ($this->shares->sessionUser !== null));
		if ($credential === null) {
			$this->deny(reason: 'credential not found', credentialId: $ask->credentialId);
		}

		if ($this->sharedOrGranted(data: $credential->jsonSerialize(), ask: $ask) === true) {
			return $credential;
		}

		return $this->admitByScope(credential: $credential, ask: $ask);
	}//end loadAdmittedCredential()

	/**
	 * Guards 1c and 1d: an explicit share or an object grant admits; neither ever denies.
	 *
	 * @param array<string, mixed>       $data The credential's serialised data.
	 * @param CredentialAdmissionRequest $ask  The asserted acting user and organisation.
	 *
	 * @return bool True when a share or an object grant admits the caller.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function sharedOrGranted(array $data, CredentialAdmissionRequest $ask): bool {

		// Guard 1c — an explicit SHARE admits, subject to the tenant edge.
		//
		// Evaluated before the scope asserts purely so that when nothing admits,
		// the reported denial is still the scope guard's specific reason rather
		// than a generic "not shared". The outcome is identical either way: this
		// branch only ever ADMITS, never denies, and a credential with no
		// `sharedWith` cannot admit here — so every pre-existing verdict is
		// unchanged.
		//
		// A share grants USE. It does not bypass anything downstream: the
		// allowedApps, provider allow-rule and host-lock guards still run on
		// every admitted call, and the secret is still injected server-side and
		// never returned (ADR-004 Rules 1 and 4).
		if ($this->shares->sharedPrincipalAdmits(
			data: $data,
			uid: $this->resolveActingIdentity(actingUserId: $ask->actingUserId),
			actingOrganisationId: $ask->actingOrganisationId
		) === true
		) {
			return true;
		}

		// Guard 1d — an OBJECT GRANT on this credential admits (task 8.4).
		//
		// A brokered credential IS an OpenRegister object, so the per-object
		// grant primitive applies to it directly. This is the bridge that lets
		// the bespoke `sharedWith[]` be retired: both are read here, so a
		// credential shared either way is admitted, and nothing has to be
		// migrated before the new path works.
		//
		// The verb is `use`, NOT `read`. Seeing that a credential exists is
		// strictly weaker than spending it (design Q6), and core's bitmask has
		// no `use` — so it rides in the share's attribute bag and is asked for
		// here, at the endpoint that performs the action, exactly as ADR-010
		// Rule 4 requires. A plain read grant does not admit a broker call.
		//
		// ADMIT-ONLY, like 1c: a credential with no grant cannot admit here, so
		// every pre-existing verdict is unchanged.
		return $this->shares->objectGrantAdmits(data: $data, actingOrganisationId: $ask->actingOrganisationId) === true;
	}//end sharedOrGranted()

	/**
	 * The uuid a credential reference stands for: a uuid as given, a name resolved to the one
	 * credential with that name the caller is admitted to.
	 *
	 * @param CredentialAdmissionRequest $ask The reference and the asserted identities.
	 *
	 * @return string The uuid, or the reference unchanged when no admitted credential has that name.
	 *
	 * @throws CredentialAccessDeniedException When the name stands for more than one admitted credential.
	 *
	 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
	 */
	public function credentialUuid(CredentialAdmissionRequest $ask): string {
		return $this->lookup->names()->uuidOf(
			ref: $ask->credentialId,
			multitenancy: ($this->shares->sessionUser !== null),
			admits: fn (string $uuid): bool => $this->admits(
				ask: new CredentialAdmissionRequest(credentialId: $uuid, actingUserId: $ask->actingUserId, actingOrganisationId: $ask->actingOrganisationId)
			)
		);
	}//end credentialUuid()

	/**
	 * Whether the caller is admitted to a credential.
	 *
	 * @param CredentialAdmissionRequest $ask The credential and the asserted identities.
	 *
	 * @return bool
	 */
	private function admits(CredentialAdmissionRequest $ask): bool {
		try {
			$this->loadAdmittedCredential(ask: $ask);
		} catch (CredentialAccessDeniedException) {
			return false;
		}

		return true;
	}//end admits()

	/**
	 * The scope half of Guard 1 — organisation membership, or personal ownership.
	 *
	 * Extracted from {@see loadAdmittedCredential()} so that chain stays under the
	 * length budget as guards are added. The order and the verdicts are unchanged:
	 * the same code, in the same sequence, one call further down.
	 *
	 * @param ObjectEntity               $credential The credential entity.
	 * @param CredentialAdmissionRequest $ask        The credential UUID (for the denial message) and the asserted
	 *                                               acting user and organisation.
	 *
	 * @return ObjectEntity The admitted credential.
	 */
	private function admitByScope(ObjectEntity $credential, CredentialAdmissionRequest $ask): ObjectEntity {
		$data = $credential->jsonSerialize();
		if (self::scopeOf(data: $data) === self::SCOPE_ORGANISATION) {
			$this->assertOrganisationMember(data: $data, ask: $ask);
			return $credential;
		}

		$this->assertPersonalOwner(credential: $credential, ask: $ask);

		return $credential;
	}//end admitByScope()

	/**
	 * Personal owner guard — UNCHANGED: admit only when the acting identity owns it.
	 *
	 * @param ObjectEntity               $credential The loaded credential entity.
	 * @param CredentialAdmissionRequest $ask        The `credential` object UUID (for logging) and the user asserted
	 *                                               by sessionless in-process callers only.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When unauthenticated or not owned.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function assertPersonalOwner(ObjectEntity $credential, CredentialAdmissionRequest $ask): void {
		$ownerUid = $this->resolveActingIdentity(actingUserId: $ask->actingUserId);
		if ($ownerUid === null) {
			$this->deny(reason: 'unauthenticated', credentialId: $ask->credentialId);
		}

		if ($credential->getOwner() !== $ownerUid) {
			$this->deny(reason: 'caller is not the credential owner', credentialId: $ask->credentialId);
		}
	}//end assertPersonalOwner()

	/**
	 * Organisation membership guard — a session member, a matching organisation assertion, or an asserted member.
	 *
	 * ADR-064 Rule 4 REQUIRES an infrastructure credential (a source/consumer secret) to be
	 * `organisation`-scoped, never `personal` — coupling it to one employee would break the
	 * integration the moment that employee leaves. But its trusted in-process consumers (an
	 * openconnector migration repair step, a background sync job) run with NO user session, so
	 * the original design D3 "no session denies" rule left org-scoped infrastructure credentials
	 * unresolvable (openregister#450). This guard therefore admits on TWO paths:
	 *
	 *   - Session present: the session is AUTHORITATIVE. Membership is resolved through
	 *     {@see OrganisationService::hasAccessToOrganisation()} (the session user is a member of —
	 *     or a Nextcloud admin over — the organisation), exactly as before. Any asserted
	 *     `actingOrganisationId` is IGNORED here, so a request-context caller can NEVER escalate
	 *     via the assertion (a session is proof of identity; the assertion is not).
	 *   - Sessionless: admit IFF a non-null `actingOrganisationId` EQUALS the credential's
	 *     `organisation`. This is the only new admit path. It is safe because the assertion is
	 *     settable only by trusted in-process code — request input never reaches it (the routed
	 *     {@see request()} passes null; the controller never reads it; {@see resolveInjectable()}
	 *     is not HTTP-routed). The match is a consistency guard so an org-A assertion cannot
	 *     resolve an org-B credential; resolution stays DECOUPLED from any individual user's
	 *     membership, which is the entire point of organisation scope (ADR-064 Rule 4).
	 *   - Sessionless, acting for a person: a trusted in-process caller that asserts
	 *     `actingUserId` (an Assistant task run from cron for its user) is admitted only when
	 *     that user exists, is enabled and is on the organisation's own member list
	 *     ({@see OrganisationService::isMemberOfOrganisation()}). A Nextcloud administrator gets
	 *     no blanket pass on this path. Any member's task may use the credential, so it is not
	 *     coupled to one employee, and the user it names could already use it in a session.
	 *
	 * @param array<string, mixed>       $data The credential's serialised data.
	 * @param CredentialAdmissionRequest $ask  The `credential` object UUID (for logging) and the organisation and user
	 *                                         asserted by sessionless in-process callers only.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the org is malformed, the session user is not a member, or the
	 *                                         sessionless caller asserts neither the credential organisation nor
	 *                                         an enabled member of it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function assertOrganisationMember(array $data, CredentialAdmissionRequest $ask): void {
		$organisation = $this->organisationOf(data: $data, credentialId: $ask->credentialId);

		// Session present: the session identity is authoritative and the asserted acting
		// organisation is ignored — membership is resolved exactly as before.
		if ($this->shares->sessionUser !== null) {
			$this->assertSessionMember(organisation: $organisation, credentialId: $ask->credentialId);
			return;
		}

		if ($this->sessionlessAdmits(organisation: $organisation, ask: $ask) === false) {
			$this->deny(
				reason: 'sessionless organisation resolution requires a matching acting organisation or an acting member',
				credentialId: $ask->credentialId
			);
		}
	}//end assertOrganisationMember()

	/**
	 * The organisation of an organisation credential, which must name one.
	 *
	 * @param array<string, mixed> $data         The credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return string The organisation.
	 *
	 * @throws CredentialAccessDeniedException When the credential names no organisation.
	 */
	private function organisationOf(array $data, string $credentialId): string {
		$organisation = (string)($data['organisation'] ?? '');
		if ($organisation === '') {
			$this->deny(reason: 'organisation credential has no organisation', credentialId: $credentialId);
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * Refuses a signed-in caller who is not a member of the credential's organisation.
	 *
	 * @param string $organisation The credential's organisation.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the session user is not a member.
	 */
	private function assertSessionMember(string $organisation, string $credentialId): void {
		if ($this->shares->principals->organisationService->hasAccessToOrganisation($organisation) === false) {
			$this->deny(reason: 'caller is not a member of the credential organisation', credentialId: $credentialId);
		}
	}//end assertSessionMember()

	/**
	 * Whether a sessionless, in-process caller may use an organisation credential.
	 *
	 * @param string                     $organisation The credential's organisation.
	 * @param CredentialAdmissionRequest $ask          The asserted acting organisation and acting user.
	 *
	 * @return bool True when the caller asserts this organisation or acts for an enabled member.
	 */
	private function sessionlessAdmits(string $organisation, CredentialAdmissionRequest $ask): bool {
		// Sessionless (in-process by construction — request input never reaches
		// actingOrganisationId). Admit when the trusted caller asserts THIS
		// credential's organisation; matching decouples resolution from any one user.
		if ($ask->actingOrganisationId !== null && $ask->actingOrganisationId === $organisation) {
			return true;
		}

		// Sessionless, acting for a named person: admitted only when that person is an
		// enabled member of the organisation, so the assertion never reaches a credential
		// its user could not use in a session of their own.
		return $this->actingUserIsMember(organisation: $organisation, actingUserId: $ask->actingUserId) === true;
	}//end sessionlessAdmits()

	/**
	 * Whether a sessionless caller's asserted user may use an organisation credential.
	 *
	 * Reached only without a session: {@see assertOrganisationMember()} returns from its
	 * session branch first. Fails closed on every gap: no asserted id, no user manager, an
	 * unknown or disabled user, or a user not on the organisation's member list. A Nextcloud
	 * administrator gets no blanket pass here.
	 *
	 * @param string      $organisation The credential's organisation UUID (non-empty).
	 * @param string|null $actingUserId The asserted user, from trusted in-process code only.
	 *
	 * @return bool True when the asserted user exists, is enabled and is a member of the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function actingUserIsMember(string $organisation, ?string $actingUserId): bool {
		$user = $this->knownUser(actingUserId: $actingUserId);
		if ($user === null || $user->isEnabled() === false) {
			return false;
		}

		return $this->shares->principals->organisationService->isMemberOfOrganisation(
			organisationUuid: $organisation,
			userId: $user->getUID()
		) === true;
	}//end actingUserIsMember()

	/**
	 * The user an asserted id names, or null without an id or a user manager.
	 *
	 * @param string|null $actingUserId The asserted user, from trusted in-process code only.
	 *
	 * @return IUser|null The user, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function knownUser(?string $actingUserId): ?IUser {
		$uid   = (string)$actingUserId;
		$users = $this->shares->principals->userManager;
		if ($users === null || $uid === '') {
			return null;
		}

		return $users->get($uid);
	}//end knownUser()

	/**
	 * Resolve a credential's scope from its serialised data (absent ⇒ personal).
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 *
	 * @return string The scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public static function scopeOf(array $data): string {
		$scope = (string)($data['scope'] ?? self::SCOPE_PERSONAL);
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end scopeOf()

	/**
	 * Resolve the identity the owner guard evaluates against (design D-K).
	 *
	 * Session identity wins UNCONDITIONALLY when a user session exists —
	 * `actingUserId` is ignored there, so a session-context caller can never
	 * impersonate another user. Only when no session exists (background /
	 * cron, in-process by construction: the HTTP controller never forwards an
	 * acting user) is a non-empty `actingUserId` honored. Returns null when
	 * neither identity exists (the caller then denies, failing closed).
	 *
	 * @param string|null $actingUserId Asserted user for sessionless in-process callers only.
	 *
	 * @return string|null The identity for the owner guard, or null when unauthenticated.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveActingIdentity(?string $actingUserId): ?string {
		if ($this->shares->sessionUser !== null) {
			return $this->shares->sessionUser->getUID();
		}

		if ($actingUserId === '') {
			return null;
		}

		return $actingUserId;
	}//end resolveActingIdentity()
	/**
	 * Log the real reason and refuse with the static message.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->lookup->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
