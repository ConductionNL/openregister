<?php

/**
 * CredentialsSharedWithCaller — the credentials other people shared with the caller.
 *
 * Backs `GET /api/credentials/shared-with-me`: reads every credential with object RBAC off
 * (the share list is the access decision) and keeps those shared with the caller for use.
 * Metadata only; a recipient never sees a secret (ADR-004 Rule 1).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use Throwable;

/**
 * Lists the credentials shared with one caller, directly or through their groups.
 */
final class CredentialsSharedWithCaller {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services (session, vault, share deriver).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The credentials others shared with this user for use, serialised.
	 *
	 * @param string $uid The signed-in caller's user id.
	 *
	 * @return array<int, array<string, mixed>> The shared credentials.
	 *
	 * @throws Throwable When the credential read fails.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	public function listFor(string $uid): array {
		$caller = new CredentialCaller(uid: $uid, groups: $this->callerGroups());

		return $this->sharedWithCaller(all: $this->credentialsWithoutRbac(), caller: $caller);
	}//end listFor()

	/**
	 * Every credential object, read with object RBAC off and multitenancy on.
	 *
	 * RBAC is off deliberately: the share list IS the access decision for shared-with-me,
	 * applied per object by the caller. A credential is not readable through object RBAC by
	 * a non-owner, so leaving RBAC on would return nothing and that endpoint would always be
	 * empty. Multitenancy is left ENFORCED (the default): a share narrows access within a
	 * tenant and must never cross one, so tenancy stays an independent gate rather than
	 * something the share list can override.
	 *
	 * @return array The credential objects.
	 *
	 * @throws Throwable When the read fails.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function credentialsWithoutRbac(): array {
		// Register/schema come from the setter context, as in index().
		$this->services->vault->objectService
			->setRegister(CredentialBrokerStoreInterface::REGISTER)
			->setSchema(CredentialBrokerStoreInterface::SCHEMA);

		return $this->services->vault->objectService->findAll(_rbac: false);
	}//end credentialsWithoutRbac()

	/**
	 * The session user's group ids, or none when no user is signed in.
	 *
	 * @return string[] The group ids.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function callerGroups(): array {
		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->services->session->groupManager->getUserGroupIds($user);
	}//end callerGroups()

	/**
	 * The credentials others shared with the caller for use, serialised.
	 *
	 * @param array            $all    Every credential object, read without RBAC.
	 * @param CredentialCaller $caller The caller and their groups.
	 *
	 * @return array<int, array<string, mixed>> The shared credentials.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function sharedWithCaller(array $all, CredentialCaller $caller): array {
		$shared = [];
		foreach ($all as $object) {
			if (($object instanceof ObjectEntity) === true && $this->sharedForUse(object: $object, caller: $caller) === true) {
				$shared[] = $object->jsonSerialize();
			}
		}

		return $shared;
	}//end sharedWithCaller()

	/**
	 * Whether someone else's credential is shared with the caller for use.
	 *
	 * The owner sees their own credentials through the ordinary index; this is about what
	 * OTHERS shared with the caller.
	 *
	 * @param ObjectEntity     $object The credential.
	 * @param CredentialCaller $caller The caller and their groups.
	 *
	 * @return bool True when the share list grants the caller `use`.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function sharedForUse(ObjectEntity $object, CredentialCaller $caller): bool {
		if ($object->getOwner() === $caller->uid) {
			return false;
		}

		$data = $object->getObject();

		return $this->services->tokens->shareDeriver->grants(
			grantee: new ShareGrantee(userId: $caller->uid, groups: $caller->groups),
			check: new ShareListCheck(sharedWith: ($data[SharePrincipalsInterface::PROP_SHARED_WITH] ?? null), permissions: ['use', null])
		);
	}//end sharedForUse()
}//end class
