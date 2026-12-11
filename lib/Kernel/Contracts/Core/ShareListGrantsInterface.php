<?php
/**
 * ShareListGrantsInterface: whether an object's share list grants a user one of the asked permissions.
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
 * The share list of an object (Core), read by callers in other areas.
 *
 * The share principal deriver (Core) answers it and Core binds it in its own map.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
 */
interface ShareListGrantsInterface {

	/**
	 * The rich share list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_WITH = 'sharedWith';

	/**
	 * The derived user principal list.
	 *
	 * @var string
	 */
	public const PROP_SHARED_USERS = 'sharedUsers';

	/**
	 * The derived group principal list.
	 *
	 * @var string
	 */
	public const PROP_SHARED_GROUPS = 'sharedGroups';

	/**
	 * Whether a valid entry of the share list names the user, or one of their groups, with one of the permissions.
	 *
	 * @param string             $userId      The user; an empty id is granted nothing.
	 * @param array<int, string> $groups      The user's groups.
	 * @param mixed              $sharedWith  The raw share list.
	 * @param array<int, mixed>  $permissions The permissions that grant (null for an entry without one).
	 *
	 * @return bool True when an entry grants.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	public function grantsAnyOf(string $userId, array $groups, mixed $sharedWith, array $permissions): bool;
}//end interface
