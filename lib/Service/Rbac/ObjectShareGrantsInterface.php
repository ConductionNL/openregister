<?php

/**
 * ObjectShareGrantsInterface: Lists, grants and revokes the shares on an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Lists, grants and revokes the shares on an object.
 *
 * One role of ObjectSharingServiceInterface: a caller that needs only this role types against it.
 */
interface ObjectShareGrantsInterface {
	/**
	 * List the grants on one object.
	 *
	 * Readable by the owner and administrators. A recipient does not get to
	 * enumerate who else an object was shared with.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 *
	 * @return array<int, array<string, mixed>> The grants.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function listGrants(ObjectEntity $object): array;

	/**
	 * Grant one principal access to one object with core permissions only.
	 *
	 * Kept for the apps that call it by class name; grantWithTerms takes the request.
	 *
	 * @param ObjectEntity $object      The object to share.
	 * @param string       $type        One of the GRANTABLE_TYPES keys.
	 * @param string       $shareWith   The principal to grant.
	 * @param integer      $permissions Core permission bitmask.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException On an unsupported type or unresolvable folder.
	 *
	 * @return array<string, mixed> The created grant.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function grant(ObjectEntity $object, string $type, string $shareWith, int $permissions = 1): array;

	/**
	 * Grant one principal access to one object, on declared terms.
	 *
	 * The grant is a real Nextcloud share on the object's folder, so core owns
	 * the record and its whole lifecycle (design D1).
	 *
	 * @param ObjectEntity $object  The object to share.
	 * @param GrantRequest $request The principal type (one of the GRANTABLE_TYPES keys), the principal and the terms.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException On an unsupported type or unresolvable folder.
	 *
	 * @return array<string, mixed> The created grant.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function grantWithTerms(ObjectEntity $object, GrantRequest $request): array;

	/**
	 * Revoke one grant.
	 *
	 * The share MUST hang on this object's own folder. Without that check an
	 * owner could revoke a share belonging to a different object by guessing its
	 * id through their own object's endpoint.
	 *
	 * @param ObjectEntity $object The object the grant belongs to.
	 * @param string $shareId The share to revoke.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException When the share is not on this object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function revoke(ObjectEntity $object, string $shareId): void;
}//end interface
