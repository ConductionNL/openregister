<?php

/**
 * ObjectPermissionCacheInterface: clearing the permission caches.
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
 * Clearing the permission caches.
 *
 * A role of ObjectAccessInterface; type a caller against the role it uses instead of the whole interface.
 */
interface ObjectPermissionCacheInterface {

	/**
	 * Forget the permission verdicts cached for this request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearPermissionCache(): void;

	/**
	 * Forget the inherit-from-public verdicts cached for one schema, or for every schema when null.
	 *
	 * @param int|null $schemaId The schema whose verdicts are forgotten; null for all.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearInheritFromPublicCache(?int $schemaId=null): void;
}//end interface
