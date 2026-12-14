<?php

/**
 * OpenRegister object relations domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface;

/**
 * The domain services of the object relations API.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsGuards {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectReadAccessInterface  $access       Resolves an object under the caller's own RBAC.
	 * @param ObjectTreeServiceInterface $trees        The bounded walk along a schema's parent property.
	 * @param ReadPurposeGuardInterface      $purposeGuard The doelbinding guard the object read runs, asked before a tree or a graph is answered.
	 * @param PermissionCheckInterface   $permissions  Asks the object's update right before a relation row is written onto it or withdrawn from it.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		public readonly ObjectReadAccessInterface $access,
		public readonly ObjectTreeServiceInterface $trees,
		public readonly ReadPurposeGuardInterface $purposeGuard,
		public readonly PermissionCheckInterface $permissions,
	) {
	}//end __construct()
}//end class
