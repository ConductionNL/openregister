<?php

/**
 * OpenRegister GraphQLResolverRights
 *
 * The schema-level and property-level RBAC collaborators of the GraphQL resolver, all reached through ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\GraphQL;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;

/**
 * The schema-level and property-level RBAC collaborators of the GraphQL resolver, all reached through ports.
 *
 * Groups collaborators of {@see GraphQLResolver} so its constructor stays small;
 * the container autowires it.
 */
final class GraphQLResolverRights {

	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectAccessInterface              $permissionHandler Schema-level permission checks (Core port)
	 * @param PropertyAccessInterface            $propertyRbac      Property read and write rules (Core port)
	 * @param ExplicitRevealMaskerInterface      $reveal            Masks explicit-reveal values (Kernel port)
	 */
	public function __construct(
		public readonly ObjectAccessInterface $permissionHandler,
		public readonly PropertyAccessInterface $propertyRbac,
		public readonly ExplicitRevealMaskerInterface $reveal,
	) {
	}//end __construct()
}//end class
