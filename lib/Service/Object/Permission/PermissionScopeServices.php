<?php

/**
 * OpenRegister permission handler scope services: object scope, per-object grants and write elevation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use OCA\OpenRegister\Kernel\Contracts\Core\WriteElevationInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Kernel\Contracts\ObjectScopeResolverInterface;

/**
 * Permission handler scope services: object scope, per-object grants and write elevation.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PermissionScopeServices {
	/**
	 * Bundle the services.
	 *
	 * @param ?ObjectScopeResolverInterface $objectScopeResolver Shared object-scope resolver; absent means a fresh one.
	 * @param ?ObjectGrantResolver          $objectGrantResolver Shared per-object grant resolver; absent means a fresh one.
	 * @param ?WriteElevationInterface      $writeElevation      The open elevation of the run in progress; absent, no refused write is elevated.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		public readonly ?ObjectScopeResolverInterface $objectScopeResolver = null,
		public readonly ?ObjectGrantResolver $objectGrantResolver = null,
		public readonly ?WriteElevationInterface $writeElevation = null,
	) {
	}//end __construct()
}//end class
