<?php

/**
 * The contract callers of ObjectScopeResolver type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Whether the object's scope admits a caller unconditionally.
 */
interface ObjectScopeAdmissionInterface {

	/**
	 * Whether a caller is admitted to a private object without an invitation.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 * @param array $userGroups The caller's group IDs.
	 * @param string|null $objectOwner The object's owner UID.
	 * @param array|null $authorization The object's `_authorization` block, which may name an
	 *                                  owning group. Omit it and only the named owner admits,
	 *                                  which is what this method did before group ownership.
	 *
	 * @return bool True when the caller is an owner or an administrator.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization = null): bool;
}//end interface
