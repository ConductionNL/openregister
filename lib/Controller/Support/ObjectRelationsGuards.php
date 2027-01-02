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

use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * The access checks of the object relations API: the object read and the update right.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsGuards {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectReadAccessInterface $access      Resolves an object under the caller's own RBAC.
	 * @param PermissionCheckInterface  $permissions Asks the object's update right before a relation row is written onto it or withdrawn from it.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		public readonly ObjectReadAccessInterface $access,
		public readonly PermissionCheckInterface $permissions,
	) {
	}//end __construct()
}//end class
