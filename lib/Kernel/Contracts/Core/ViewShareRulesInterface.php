<?php

/**
 * Core port: the access a shared view grants, read the way a saved view reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What a caller outside Core asks about the access a shared row grants, such as a record template
 * that shares the way a saved view does.
 *
 * Implemented by Service/Rbac/ViewShareResolver, which also keeps the access levels.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ViewShareRulesInterface {

	/**
	 * The owner of the row, or an administrator acting as one.
	 *
	 * @var string
	 */
	public const ACCESS_OWNER = 'owner';

	/**
	 * A member of a group shared in `write` mode.
	 *
	 * @var string
	 */
	public const ACCESS_WRITE = 'write';

	/**
	 * A member of a group shared in `read` mode, or anybody on a public row.
	 *
	 * @var string
	 */
	public const ACCESS_READ = 'read';

	/**
	 * The access a caller holds on one row: owner, write or read, or null when it grants nothing.
	 *
	 * @param array<string, mixed> $view  The row, as the entity serialises it.
	 * @param ViewerReach          $reach The caller and their group ids.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function accessOf(array $view, ViewerReach $reach): ?string;

	/**
	 * Whether the caller may administer the row: its owner, or an administrator.
	 *
	 * @param array<string, mixed> $view  The row.
	 * @param ViewerReach          $reach The caller and whether they administer the instance.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function mayAdministerAs(array $view, ViewerReach $reach): bool;
}//end interface
