<?php

/**
 * Object sharing request params — the grant, link and invitation terms a sharing request carries.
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
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantTerms;
use OCA\OpenRegister\Service\Rbac\LinkInvitation;
use OCA\OpenRegister\Service\Rbac\LinkProtection;
use OCP\IRequest;

/**
 * Reads the permissions, the principal and the link protection from a sharing request.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectSharingRequestParams {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The sharing request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The requested permission bitmask, defaulting to READ.
	 *
	 * Defaulting to read is the safe direction: a grant or link that silently
	 * carried write because the caller omitted a field would be the wrong surprise.
	 *
	 * @return integer The bitmask.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function permissions(): int {
		$requested = $this->request->getParam('permissions');
		if (is_numeric($requested) === true) {
			return (int)$requested;
		}

		return 1;
	}//end permissions()

	/**
	 * The grant the request asks for: a principal (a user by default) and the permission bitmask.
	 *
	 * @param int $permissions The permission bitmask asked for.
	 *
	 * @return GrantRequest The grant to store.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function grant(int $permissions): GrantRequest {
		return new GrantRequest(
			type: (string)($this->request->getParam('type') ?? 'user'),
			shareWith: (string)($this->request->getParam('shareWith') ?? ''),
			terms: new GrantTerms(permissions: $permissions)
		);
	}//end grant()

	/**
	 * The link or invitation the request describes: its permissions (READ unless asked otherwise), password and expiry.
	 *
	 * @param string|null $recipient The address to invite, or null for a link.
	 *
	 * @return LinkInvitation The invitation.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function invitation(?string $recipient): LinkInvitation {
		$protection = new LinkProtection(password: $this->optional(name: 'password'), expiration: $this->optional(name: 'expiration'));

		return new LinkInvitation(recipient: $recipient, permissions: $this->permissions(), protection: $protection);
	}//end invitation()

	/**
	 * A request parameter, or null when it is absent or blank.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The value.
	 */
	private function optional(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end optional()
}//end class
