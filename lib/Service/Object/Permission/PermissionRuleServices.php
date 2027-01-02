<?php

/**
 * OpenRegister permission handler rule services: match evaluation, events and scope resolution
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

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Permission handler rule services: match evaluation, events and scope resolution.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PermissionRuleServices {
	/**
	 * Bundle the services.
	 *
	 * @param ConditionMatcherInterface $conditionMatcher Shared PHP-side match evaluator (ADR-011).
	 * @param ?IEventDispatcher       $eventDispatcher  Optional dispatcher for custom-scope events.
	 * @param PermissionScopeServices $scopes           Object scope, per-object grants and write elevation.
	 * @param PermissionPartyServices $parties          Party role slots, break-glass and relationship grants.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		public readonly ConditionMatcherInterface $conditionMatcher,
		public readonly ?IEventDispatcher $eventDispatcher = null,
		public readonly PermissionScopeServices $scopes = new PermissionScopeServices(),
		public readonly PermissionPartyServices $parties = new PermissionPartyServices(),
	) {
	}//end __construct()
}//end class
