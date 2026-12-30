<?php

/**
 * AggregateVisibilities: the aggregate visibility check Core owns, built for a caller outside Core.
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
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AggregateVisibilityInterface;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;

/**
 * Builds Core's AggregateVisibility over a property RBAC handler, for callers outside
 * Core (the GraphQL type mapper) that ask whether a property may be carried or
 * described, so such a caller names no Core rule class.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class AggregateVisibilities {

	/**
	 * Not instantiated: a holder of one builder.
	 */
	private function __construct() {
	}//end __construct()

	/**
	 * The aggregate visibility check over the given handler.
	 *
	 * @param PropertyRbacHandlerInterface $rbac The handler that answers per-property authorization.
	 *
	 * @return AggregateVisibilityInterface The check, the same one RbacRuleChecks::aggregateVisibility() builds.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacRuleChecks is the named builder of the RBAC rule checks.
	 */
	public static function over(PropertyRbacHandlerInterface $rbac): AggregateVisibilityInterface {
		return RbacRuleChecks::aggregateVisibility(rbac: $rbac);
	}//end over()
}//end class
