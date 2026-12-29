<?php

/**
 * Opens an action's declared elevation around its body.
 *
 * Resolves the action's `elevate` entries once and runs the body inside the
 * elevation scope, attributed to the action and the person.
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

/**
 * Runs an action body with its declared elevation open.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionElevationScope is the request-scoped elevation frame.
 */
final class ObjectActionElevator {

	/**
	 * Run the body with the action's elevation open.
	 *
	 * @param ObjectActionDefinition       $definition The action.
	 * @param string|null                  $person     The acting person's uid.
	 * @param ObjectActionElevationEntries $entries    Resolves the `elevate` entries.
	 * @param callable                     $operation  The body.
	 *
	 * @return mixed Whatever the body returned.
	 */
	public function run(ObjectActionDefinition $definition, ?string $person, ObjectActionElevationEntries $entries, callable $operation): mixed {
		$elevation = new ActionElevation(
			action: $definition->key,
			person: $person,
			entries: $entries->resolve(entries: $definition->elevate)
		);

		return ObjectActionElevationScope::run(elevation: $elevation, operation: $operation);
	}//end run()

}//end class
