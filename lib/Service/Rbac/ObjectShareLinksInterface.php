<?php

/**
 * ObjectShareLinksInterface: Creates share links and e-mail invitations for an object, and sets the sharing scope of a table.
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
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Creates share links and e-mail invitations for an object, and sets the sharing scope of a table.
 *
 * One role of ObjectSharingServiceInterface: a caller that needs only this role types against it.
 */
interface ObjectShareLinksInterface {
	/**
	 * Create a tokenised LINK to an object, optionally expiring and passworded.
	 *
	 * A link is a CAPABILITY, not a principal grant: it admits whoever presents
	 * the token, so it is deliberately absent from
	 * {@see ObjectGrantResolver::PRINCIPAL_SHARE_TYPES} and is never resolved by
	 * the RBAC filter. It is decided on the public entry point instead, from the
	 * token itself.
	 *
	 * That distinction is what reconciles this with ADR-006 (design Q4): the ADR
	 * says publication is a schema-level RBAC change and not a per-object data
	 * flag, and a revocable, expiring, core-issued bearer token is neither of
	 * those things.
	 *
	 * Everything about the token's lifecycle — generation, expiry enforcement,
	 * password hashing, revocation — stays core's.
	 *
	 * @param ObjectEntity   $object     The object to link.
	 * @param LinkInvitation $invitation The permissions (READ unless asked otherwise) and the link's protection:
	 *                                   an optional password and expiry (any format DateTime parses).
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException On an unresolvable folder or a bad expiry.
	 *
	 * @return array<string, mixed> The created link, including its token.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function createLink(ObjectEntity $object, LinkInvitation $invitation): array;

	/**
	 * Invite an EMAIL ADDRESS to an object.
	 *
	 * `TYPE_EMAIL` is core's account-less link addressed to an address — the
	 * Files behaviour, chosen deliberately (design Q2), because requiring the
	 * recipient to already have an account defeats inviting a colleague who does
	 * not have one.
	 *
	 * The message carries no object data: the recipient follows the invitation to
	 * reach the object, so revoking it still works after the mail has been sent.
	 * Delivery is core's mailer, not ours.
	 *
	 * @param ObjectEntity   $object     The object to share.
	 * @param LinkInvitation $invitation The address to invite, the permissions (READ unless asked otherwise) and
	 *                                   the invitation's protection: an optional password and expiry.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException On a missing address or unresolvable folder.
	 *
	 * @return array<string, mixed> The created invitation.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function inviteByEmail(ObjectEntity $object, LinkInvitation $invitation): array;

	/**
	 * Set one object's scope, as its owner or an administrator.
	 *
	 * @param RegisterSchema $table  The register and schema the object lives in.
	 * @param ScopeChange    $change The object and the requested scope.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor admin.
	 * @throws \InvalidArgumentException When the scope is not in the vocabulary.
	 *
	 * @return array<string, mixed> The stored authorization block after the write.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function setScope(RegisterSchema $table, ScopeChange $change): array;
}//end interface
