<?php

/**
 * GrantShareTerms: the terms on a share and the grant record it makes.
 *
 * Split out of ObjectSharingService, which keeps the owner checks and the audit.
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

use OCP\Share\IShare;

/**
 * Applies a grant's terms to a share and shapes a created share as the grant record the caller and the audit trail see.
 *
 * Holds no state: every method reads or writes only the share it is handed.
 */
class GrantShareTerms {

	/**
	 * What one listed share grants: to whom, which permissions, until when, and the sharer's note.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array{sharedWith: string, permissions: int, expiration: string|null, note: string} The terms.
	 */
	public function shareTerms(IShare $share): array {
		return [
			'sharedWith' => $share->getSharedWith(),
			'permissions' => $share->getPermissions(),
			'expiration' => $share->getExpirationDate()?->format('c'),
			// The sharer's note; a migration marks the grants it made with it.
			'note' => $share->getNote(),
		];
	}//end shareTerms()

	/**
	 * The created share's identity, so a caller that keeps the grant can later tell it from another share.
	 *
	 * @param IShare $created The created share.
	 *
	 * @return array{nodeId: int, sharedBy: string, shareType: int} The identity.
	 */
	public function shareIdentity(IShare $created): array {
		return [
			'nodeId' => (int)$created->getNodeId(),
			'sharedBy' => (string)$created->getSharedBy(),
			'shareType' => (int)$created->getShareType(),
		];
	}//end shareIdentity()

	/**
	 * Put a grant's verbs, end and note on the share being built.
	 *
	 * @param IShare     $share The share being built.
	 * @param GrantTerms $terms The declared terms.
	 *
	 * @return void
	 */
	public function applyTerms(IShare $share, GrantTerms $terms): void {
		$this->applyVerbs(share: $share, verbs: $terms->verbs);
		if ($terms->expiresAt !== null) {
			$share->setExpirationDate($terms->expiresAt);
		}

		// The platform share's own note field (platform-share-provider 1.3).
		if ($terms->note !== null && trim($terms->note) !== '') {
			$share->setNote($terms->note);
		}
	}//end applyTerms()

	/**
	 * The grant as it is returned and recorded.
	 *
	 * @param IShare       $created The created share.
	 * @param GrantRequest $request The grant type and the verbs asked for.
	 *
	 * @return array<string, mixed> The grant.
	 */
	public function grantRecord(IShare $created, GrantRequest $request): array {
		return [
			'id' => $created->getFullId(),
			'type' => $request->type,
			'sharedWith' => $created->getSharedWith(),
			'permissions' => $created->getPermissions(),
			'verbs' => array_values($request->terms->verbs),
		];
	}//end grantRecord()

	/**
	 * A link-style share as the audit trail records it: no verbs, never its token.
	 *
	 * @param IShare      $created    The created share.
	 * @param string|null $sharedWith The address it is shared with, or null for a public link.
	 *
	 * @return array{id: string, type: string, sharedWith: string|null, permissions: int, verbs: array} The grant.
	 */
	public function linkGrant(IShare $created, ?string $sharedWith): array {
		return [
			'id' => $created->getFullId(),
			'type' => 'link',
			'sharedWith' => $sharedWith,
			'permissions' => $created->getPermissions(),
			'verbs' => [],
		];
	}//end linkGrant()

	/**
	 * An e-mail invitation as it is returned: its address and token, never its password.
	 *
	 * @param IShare $created The created share.
	 *
	 * @return array<string, mixed> The invitation.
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
	 * Attach extension verbs to a share.
	 *
	 * Stored as JSON in `IShare`'s attribute bag under OpenRegister's own scope,
	 * which is the extension point other Nextcloud apps use for exactly this.
	 * Values are filtered to non-empty strings so a malformed request cannot put
	 * an object or a null into the bag and have the read side trip over it.
	 *
	 * @param IShare $share The share being built.
	 * @param string[] $verbs The verbs to carry.
	 *
	 * @return void
	 */
	private function applyVerbs(IShare $share, array $verbs): void {
		$clean = $this->cleanVerbs(verbs: $verbs);
		if (empty($clean) === true) {
			return;
		}

		$attributes = ($share->getAttributes() ?? $share->newAttributes());
		$attributes->setAttribute(
			ShareGrantAttributes::VERB_ATTRIBUTE_SCOPE,
			ShareGrantAttributes::VERB_ATTRIBUTE_KEY,
			json_encode($clean)
		);
		$share->setAttributes($attributes);
	}//end applyVerbs()

	/**
	 * The verbs that are non-empty strings, each once, in order.
	 *
	 * @param array<mixed> $verbs The verbs asked for.
	 *
	 * @return string[] The verbs to store.
	 */
	private function cleanVerbs(array $verbs): array {
		return array_values(
			array_unique(
				array_filter($verbs, static fn ($verb) => is_string($verb) === true && trim($verb) !== '')
			)
		);
	}//end cleanVerbs()
}//end class
