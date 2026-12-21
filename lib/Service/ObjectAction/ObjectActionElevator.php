<?php

/**
 * Runs an action's body with the action's declared elevation open, attributed to the person.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCP\IUserSession;

/**
 * Runs an action's body with the action's declared elevation open, attributed to the person.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionElevationScope is the request-scoped elevation frame.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */
class ObjectActionElevator {
	/**
	 * Constructor.
	 *
	 * @param ObjectActionElevationEntries $entries     Resolves the declared (register, schema, verb) entries.
	 * @param IUserSession                 $userSession The person the elevated writes are attributed to.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public function __construct(
		private readonly ObjectActionElevationEntries $entries,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Run the body with the action's elevation open; it closes when the body returns or throws.
	 *
	 * @param ObjectActionDefinition $definition The action.
	 * @param callable               $operation  The body.
	 *
	 * @return mixed Whatever the body returned.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public function run(ObjectActionDefinition $definition, callable $operation): mixed {
		$elevation = new ActionElevation(
			action: $definition->key,
			person: $this->userSession->getUser()?->getUID(),
			entries: $this->entries->resolve(entries: $definition->elevate)
		);

		return ObjectActionElevationScope::run(elevation: $elevation, operation: $operation);
	}//end run()
}//end class
