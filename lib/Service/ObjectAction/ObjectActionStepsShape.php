<?php

/**
 * The shape of a `steps` action body, and why a declaration is refused.
 *
 * ```json
 * "x-openregister-action": {
 *   "notify": { "name": "Notify", "steps": [ { "type": "notification", "config": { "to": "@owner" } } ] }
 * }
 * ```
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
 * @spec openspec/specs/declared-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

/**
 * Shape-checks `steps` bodies.
 *
 * @spec openspec/specs/declared-actions/spec.md
 */
final class ObjectActionStepsShape {

	/**
	 * Refusals about the shape of a `steps` body.
	 *
	 * Whether each step names a known node with a sound config is asked of
	 * the node registry when the steps are lowered.
	 *
	 * @param string $key   The action key.
	 * @param mixed  $steps The declared steps.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	public static function refusals(string $key, mixed $steps): array {
		if (self::isStepList(steps: $steps) === false) {
			return [sprintf('Action "%s": "steps" must be a non-empty list of flow steps.', $key)];
		}

		foreach ($steps as $index => $step) {
			$refusal = self::stepRefusal(prefix: sprintf('Action "%s": step %d', $key, ($index + 1)), step: $step);
			if ($refusal !== null) {
				return [$refusal];
			}
		}

		return [];
	}//end refusals()

	/**
	 * Whether declared steps are a non-empty list.
	 *
	 * @param mixed $steps The declared steps.
	 *
	 * @return bool True when they are.
	 */
	private static function isStepList(mixed $steps): bool {
		return is_array($steps) === true && $steps !== [] && array_is_list($steps) === true;
	}//end isStepList()

	/**
	 * The refusal one step earns.
	 *
	 * @param string $prefix The refusal's opening, naming the action and the step's position from 1.
	 * @param mixed  $step   The step.
	 *
	 * @return string|null The refusal.
	 */
	private static function stepRefusal(string $prefix, mixed $step): ?string {
		if (is_array($step) === false || self::namesType(step: $step) === false) {
			return $prefix.' must name its node "type".';
		}

		return self::configRefusal(prefix: $prefix, step: $step);
	}//end stepRefusal()

	/**
	 * Why a step's config is malformed, or null.
	 *
	 * @param string $prefix The refusal's opening, naming the action and the step's position from 1.
	 * @param array  $step   The step, which names its type.
	 *
	 * @return string|null The refusal.
	 */
	private static function configRefusal(string $prefix, array $step): ?string {
		if (array_key_exists('config', $step) === true && is_array($step['config']) === false) {
			return $prefix.' has a "config" that is not an object.';
		}

		return null;
	}//end configRefusal()

	/**
	 * Whether a step names its node type.
	 *
	 * @param array<mixed> $step The step.
	 *
	 * @return bool True when `type` is a non-blank string.
	 */
	private static function namesType(array $step): bool {
		return is_string($step['type'] ?? null) === true && trim((string)$step['type']) !== '';
	}//end namesType()
}//end class
