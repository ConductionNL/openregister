<?php
/**
 * UnconditionalAdmissionInterface: whether a caller is admitted to an object whatever its scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The one definition of "admitted unconditionally": an administrator, a member of
 * the owner group, or the named owner of the object.
 *
 * Core's scope resolver owns the answer and the read side uses it; areas above
 * Core that guard a write by the same rule (who may change an object's followers)
 * ask through this contract, bound in Core's own map, so the two cannot drift.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
interface UnconditionalAdmissionInterface {

	/**
	 * Whether the caller is admitted whatever the object's scope.
	 *
	 * @param string|null $userId        The caller, or null when anonymous.
	 * @param array       $userGroups    The caller's group ids.
	 * @param string|null $objectOwner   The object's owner uid.
	 * @param array|null  $authorization The object's `_authorization` block, which may name an owning group.
	 *
	 * @return bool True when the caller is admitted unconditionally.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization = null): bool;
}//end interface
