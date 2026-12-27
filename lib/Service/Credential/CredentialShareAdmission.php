<?php

/**
 * OpenRegister CredentialShareAdmission
 *
 * Whether a share or a per-object grant admits the identity acting on a brokered credential (Guards 1c and 1d).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;
use OCP\IUser;

/**
 * The admit-only share and grant guards of the credential broker.
 *
 * Both guards only ever admit: a credential without a share or a grant falls
 * through to the broker's scope guards, so their verdicts are unchanged. The
 * broker builds one per check, bound to the session user it sees at that
 * moment (null while it acts for a background user).
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
 */
final readonly class CredentialShareAdmission {
	/**
	 * Constructor.
	 *
	 * @param CredentialPrincipals              $principals      The organisation service and the group and user managers.
	 * @param IUser|null                        $sessionUser     The session user the broker sees, null when sessionless.
	 * @param SharePrincipalsInterface|null     $sharePrincipals Reads a credential's share list (Guard 1c); null admits no share.
	 * @param ObjectGrantResolverInterface|null $objectGrants    Per-object grant resolver for Guard 1d; null admits no grant.
	 */
	public function __construct(
		private CredentialPrincipals $principals,
		private ?IUser $sessionUser,
		private ?SharePrincipalsInterface $sharePrincipals = null,
		private ?ObjectGrantResolverInterface $objectGrants = null,
	) {
	}//end __construct()

	/**
	 * Whether an explicit share admits the acting identity (Guard 1c).
	 *
	 * Returns a boolean rather than denying, so a failed share falls through to
	 * the scope guards and their specific denial reasons. It admits only on a
	 * positive match and fails closed on everything else: no acting identity, an
	 * absent or malformed `sharedWith`, an unresolvable principal, or a principal
	 * outside the credential's organisation.
	 *
	 * TENANT EDGE: when the credential declares an `organisation`, a named
	 * principal is admitted ONLY if it is also inside that organisation. A share
	 * narrows access within a tenant; it can never cross one, and a group is
	 * never consulted as the tenant key (ADR-002 Rule 1) — the organisation UUID
	 * is.
	 *
	 * GROUPS come from the acting identity, resolved the same way the owner guard
	 * resolves it: the session when there is one, otherwise the trusted
	 * in-process `actingUserId` assertion (never request input). With no group
	 * manager wired, no group resolves and a group share admits nobody.
	 *
	 * @param array<string, mixed> $data                 The credential's serialised data.
	 * @param string|null          $uid                  The acting identity the broker resolved, null when unauthenticated.
	 * @param string|null          $actingOrganisationId Organisation asserted by sessionless in-process callers only.
	 *
	 * @return bool True when a share admits the acting identity.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-broker/spec.md#requirement-share-principal-broker-guard
	 */
	public function sharedPrincipalAdmits(array $data, ?string $uid, ?string $actingOrganisationId = null): bool {
		$sharedWith = $this->sharesFor(data: $data, uid: $uid);
		if ($sharedWith === null) {
			return false;
		}

		if ($this->shareWithinTenant(data: $data, actingOrganisationId: $actingOrganisationId) === false) {
			return false;
		}

		// A credential share grants `use`. The schema's `default: use` is not
		// applied to stored data, so an entry that omits `permission` is treated
		// as the default here rather than being silently dropped.
		return $this->sharePrincipals?->grants(
			grantee: new ShareGrantee(userId: (string)$uid, groups: $this->groupsOf(uid: (string)$uid)),
			check: new ShareListCheck(sharedWith: $sharedWith, permissions: ['use', null])
		) === true;
	}//end sharedPrincipalAdmits()

	/**
	 * The share list a credential holds for an acting identity: null when there is no acting
	 * identity, or no shares (see sharesOf()).
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string|null          $uid  The acting identity, null when unauthenticated.
	 *
	 * @return array<mixed>|null The non-empty share list, or null.
	 */
	private function sharesFor(array $data, ?string $uid): ?array {
		if ($uid === null) {
			return null;
		}

		return $this->sharesOf(data: $data);
	}//end sharesFor()

	/**
	 * The share list of a credential, or null when it has none or no share check is wired.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 *
	 * @return array<mixed>|null The non-empty share list, or null.
	 */
	private function sharesOf(array $data): ?array {
		$sharedWith = ($data[SharePrincipalsInterface::PROP_SHARED_WITH] ?? null);
		if ($this->sharePrincipals === null || is_array($sharedWith) === false || $sharedWith === []) {
			return null;
		}

		return $sharedWith;
	}//end sharesOf()

	/**
	 * Whether a per-object GRANT admits the acting identity (Guard 1d).
	 *
	 * A brokered credential is an OpenRegister object, so the object-grant
	 * primitive addresses it directly by UUID — no second share shape is needed
	 * here, which is the whole point of task 8.4.
	 *
	 * THE VERB IS `use`, NOT `read`. Being able to see that a credential exists
	 * is strictly weaker than being able to spend it (design Q6), and core's
	 * permission bitmask has no `use` to carry. So the verb rides in the share's
	 * attribute bag and is asked for HERE — at the endpoint that performs the
	 * action — which is what ADR-010 Rule 4 requires and what keeps the RBAC
	 * evaluator answering only for verbs it defines. A plain read grant on a
	 * credential does not admit a broker call.
	 *
	 * TENANT EDGE: identical to Guard 1c's. When the credential declares an
	 * organisation, a grant admits only inside it. The same helper decides both,
	 * so the two guards cannot drift on the edge that matters most.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string|null $actingOrganisationId Asserted organisation for sessionless in-process callers.
	 *
	 * @return bool True when a grant carrying `use` admits the acting identity.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
	 */
	public function objectGrantAdmits(array $data, ?string $actingOrganisationId = null): bool {
		if ($this->objectGrants === null) {
			// Fail CLOSED. No resolver means no grant, which denies rather than
			// admits — and 1c plus the scope guards still run.
			return false;
		}

		$uuid = (string)($data['id'] ?? $data['uuid'] ?? '');
		if ($uuid === '') {
			return false;
		}

		if ($this->shareWithinTenant(data: $data, actingOrganisationId: $actingOrganisationId) === false) {
			return false;
		}

		$userId = $this->sessionUser?->getUID();

		return $this->objectGrants->grantCarriesVerb(lookup: new GrantLookup(userId: $userId, objectUuid: $uuid), verb: 'use');
	}//end objectGrantAdmits()

	/**
	 * Whether the acting identity is inside the credential's organisation, when it declares one.
	 *
	 * A credential with no `organisation` carries no tenant constraint (a purely
	 * personal credential), so a share on it is bounded only by its principals.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string|null $actingOrganisationId Asserted organisation for sessionless in-process callers only.
	 *
	 * @return bool True when there is no tenant constraint, or the caller satisfies it.
	 */
	private function shareWithinTenant(array $data, ?string $actingOrganisationId = null): bool {
		$organisation = (string)($data['organisation'] ?? '');
		if ($organisation === '') {
			return true;
		}

		// Session present: the session is authoritative and any asserted
		// organisation is ignored, so a request-context caller can never escalate
		// by asserting one.
		if ($this->sessionUser !== null) {
			return $this->principals->organisationService->hasAccessToOrganisation($organisation) === true;
		}

		return $actingOrganisationId !== null && $actingOrganisationId === $organisation;
	}//end shareWithinTenant()

	/**
	 * The acting identity's group ids.
	 *
	 * Resolves through the session user when there is one, else through the
	 * asserted uid. Returns an empty list when groups cannot be resolved, which
	 * makes a group share admit nobody rather than everybody.
	 *
	 * @param string $uid The acting user id.
	 *
	 * @return string[] Group ids, empty when unresolvable.
	 */
	private function groupsOf(string $uid): array {
		if ($this->principals->groupManager === null) {
			return [];
		}

		$user = $this->sessionUser;
		if ($user === null || $user->getUID() !== $uid) {
			$user = $this->principals->userManager?->get($uid);
		}

		if ($user === null) {
			return [];
		}

		return $this->principals->groupManager->getUserGroupIds($user);
	}//end groupsOf()
}//end class
