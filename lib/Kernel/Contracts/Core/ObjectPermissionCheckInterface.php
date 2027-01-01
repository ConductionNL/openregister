<?php

/**
 * ObjectPermissionCheckInterface: whether the current user may act on a schema, an object, a group rule or a transition.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\TransitionGate;

/**
 * Whether the current user may act on a schema, an object, a group rule or a transition.
 *
 * A role of ObjectAccessInterface; type a caller against the role it uses instead of the whole interface.
 */
interface ObjectPermissionCheckInterface {

	/**
	 * Whether the asked action is permitted.
	 *
	 * @param PermissionAsk $ask The schema, action and subject asked about.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasPermission(PermissionAsk $ask): bool;

	/**
	 * Refuse the action on a schema when the caller may not take it.
	 *
	 * The options name the user, the object owner, the object and the register
	 * the question is about; the default asks it of the session user alone.
	 *
	 * @param Schema                 $schema  The schema.
	 * @param string                 $action  The action (read, create, update, delete, ...).
	 * @param PermissionCheckOptions $options Who asks, and about which object.
	 *
	 * @return void
	 *
	 * @throws \Exception When the action is not permitted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function checkPermission(Schema $schema, string $action, PermissionCheckOptions $options=new PermissionCheckOptions()): void;

	/**
	 * Whether a group rule lets the caller take an action.
	 *
	 * @param GroupRuleRequest $request The authorization, action and subject.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasGroupPermission(GroupRuleRequest $request): bool;

	/**
	 * Whether a user may perform a lifecycle transition that declares an `authorization` list (fail-closed).
	 *
	 * @param TransitionGate $gate   The permitted group ids / `{role}` entries and the schema they belong to.
	 * @param string|null    $userId Caller uid, or null for an anonymous principal.
	 *
	 * @return bool True when the caller is authorised.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	public function isTransitionAuthorized(TransitionGate $gate, ?string $userId): bool;
}//end interface
