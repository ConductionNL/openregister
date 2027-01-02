<?php

/**
 * LinkShareRecords: The grant and invitation records of a link or email share.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Share\IShare;

/**
 * The grant and invitation records of a link or email share.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class LinkShareRecords {

	/**
	 * An e-mail invitation as it is returned: its address and token, never its password.
	 *
	 * @param IShare $created The created share.
	 *
	 * @return array<string, mixed> The invitation.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function emailInvitation(IShare $created): array {
		return [
			'id' => $created->getFullId(),
			'type' => 'email',
			'sharedWith' => $created->getSharedWith(),
			'token' => $created->getToken(),
			'permissions' => $created->getPermissions(),
			'expiration' => $created->getExpirationDate()?->format('c'),
		];
	}//end emailInvitation()

	/**
	 * A public link as it is returned to its creator: its token, and whether a
	 * password protects it, never the password.
	 *
	 * @param IShare $created The created share.
	 *
	 * @return array<string, mixed> The link.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function link(IShare $created): array {
		return [
			'id' => $created->getFullId(),
			'type' => 'link',
			'token' => $created->getToken(),
			'permissions' => $created->getPermissions(),
			'expiration' => $created->getExpirationDate()?->format('c'),
			'hasPassword' => ($created->getPassword() !== null),
		];
	}//end link()

	/**
	 * A link-style share as the audit trail records it: no verbs, never its token.
	 *
	 * @param IShare      $created    The created share.
	 * @param string|null $sharedWith The address it is shared with, or null for a public link.
	 *
	 * @return array{id: string, type: string, sharedWith: string|null, permissions: int, verbs: array} The grant.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function grant(IShare $created, ?string $sharedWith): array {
		return [
			'id' => $created->getFullId(),
			'type' => 'link',
			'sharedWith' => $sharedWith,
			'permissions' => $created->getPermissions(),
			'verbs' => [],
		];
	}//end grant()
}//end class
