<?php

/**
 * Why a declared action's shape may not be saved.
 *
 * Judged without a database: one body, a transition the lifecycle declares,
 * inputs that are a JSON Schema object, a `when` that is JSONLogic, surfaces
 * from the vocabulary, a mode and a `next` hint that exist. The elevation
 * rules are {@see ObjectActionElevation}'s.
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
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Service\Flow\FlowExpression;
use OCA\OpenRegister\Service\Flow\FlowNextHint;

/**
 * The shape refusals of one declared action.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionElevation::refusals() is a stateless reader; the save path
 *   and the read path must reach the same answer.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
 */
final class ObjectActionShape {

	/**
	 * The schema rules a set of declared actions is checked against.
	 *
	 * @param array<string, mixed>      $lifecycle     The schema lifecycle; [] skips the transition check.
	 * @param array<string, mixed>|null $authorization The schema's authorization block; null skips the elevate grant check.
	 *
	 * @return SchemaRules The rules.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
	 */
	public static function rulesFor(array $lifecycle, ?array $authorization): SchemaRules {
		return new SchemaRules(lifecycle: $lifecycle, authorization: $authorization);
	}//end rulesFor()

	/**
	 * The refusals of every declared action, keyed by action, in declaration order.
	 *
	 * @param array<string, array<string, mixed>> $declarations Action key => declared entry.
	 * @param SchemaRules                         $rules        The schema lifecycle and authorization block.
	 *
	 * @return array<string, list<string>> Action key => its refusals; an empty list when the entry is sound.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
	 */
	public static function refusalsIn(array $declarations, SchemaRules $rules): array {
		$keys = array_keys($declarations);

		return array_combine(
			$keys,
			array_map(
				static fn (string $key, array $definition): array => self::refusals(
					action: new ObjectActionEntry(key: $key, definition: $definition),
					rules: $rules
				),
				$keys,
				$declarations
			)
		);
	}//end refusalsIn()

	/**
	 * The refusals one declared action earns.
	 *
	 * @param ObjectActionEntry $action The action key and its declared entry.
	 * @param SchemaRules       $rules  The schema lifecycle and authorization block it is checked against.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
	 */
	public static function refusals(ObjectActionEntry $action, SchemaRules $rules): array {
		$bodies = ObjectActionDefinition::bodiesOf(definition: $action->definition);
		if (count($bodies) > 1) {
			return [sprintf('Action "%s": an action has one body, but this one declares %s.', $action->key, implode(' and ', $bodies))];
		}

		return array_values(array_merge(
			self::bodyRefusals(action: $action, lifecycle: $rules->lifecycle),
			self::inputRefusals(action: $action),
			self::surfaceRefusals(action: $action),
			self::modeRefusals(action: $action),
			ObjectActionElevation::refusals(action: $action, authorization: $rules->authorization)
		));
	}//end refusals()

	/**
	 * The refusals one declared entry earns, from the raw declaration and the schema's rules.
	 *
	 * @param string                    $key           The action key.
	 * @param array<string, mixed>      $definition    The declared entry.
	 * @param array<string, mixed>      $lifecycle     The lifecycle a `transition` must name, or [] to skip that check.
	 * @param array<string, mixed>|null $authorization The schema's authorization block for `elevate`, or null when unknown.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
	 */
	public static function declarationRefusals(string $key, array $definition, array $lifecycle, ?array $authorization): array {
		return self::refusals(
			action: new ObjectActionEntry(key: $key, definition: $definition),
			rules: new SchemaRules(lifecycle: $lifecycle, authorization: $authorization)
		);
	}//end declarationRefusals()

	/**
	 * Refusals about the body itself.
	 *
	 * @param ObjectActionEntry    $action    The declared action.
	 * @param array<string, mixed> $lifecycle The schema lifecycle; [] skips the transition check.
	 *
	 * @return list<string> The refusals.
	 */
	private static function bodyRefusals(ObjectActionEntry $action, array $lifecycle): array {
		return match (ObjectActionDefinition::bodiesOf(definition: $action->definition)[0] ?? null) {
			ObjectActionDefinition::KIND_TRANSITION => self::transitionRefusals(action: $action, lifecycle: $lifecycle),
			ObjectActionDefinition::KIND_STEPS => self::stepsRefusals(key: $action->key, steps: $action->definition[ObjectActionDefinition::KIND_STEPS]),
			ObjectActionDefinition::KIND_SELF_ASSIGN => ObjectActionSelfAssignShape::refusals(key: $action->key, definition: $action->definition),
			default => [],
		};
	}//end bodyRefusals()

	/**
	 * Refusals about a `transition` body.
	 *
	 * A lifecycle in `provider` or `graph` mode answers its transitions at run
	 * time, so only a static `transitions` map can be checked here.
	 *
	 * @param ObjectActionEntry    $action    The declared action, with a `transition` body.
	 * @param array<string, mixed> $lifecycle The schema lifecycle; [] skips the check.
	 *
	 * @return list<string> The refusals.
	 */
	private static function transitionRefusals(ObjectActionEntry $action, array $lifecycle): array {
		$transition = $action->definition[ObjectActionDefinition::KIND_TRANSITION];
		if (is_string($transition) === false || trim($transition) === '') {
			return [sprintf('Action "%s": "transition" must name a lifecycle transition.', $action->key)];
		}

		$declared = self::declaredTransitions(lifecycle: $lifecycle);
		if ($declared !== [] && array_key_exists($transition, $declared) === false) {
			return [sprintf('Action "%s": the lifecycle declares no transition "%s".', $action->key, $transition)];
		}

		return [];
	}//end transitionRefusals()

	/**
	 * The lifecycle's static `transitions` map, [] when it declares none or not as a map.
	 *
	 * @param array<string, mixed> $lifecycle The schema lifecycle.
	 *
	 * @return array<mixed> The declared transitions, keyed by transition key.
	 */
	private static function declaredTransitions(array $lifecycle): array {
		$transitions = ($lifecycle['transitions'] ?? []);
		if (is_array($transitions) === false) {
			return [];
		}

		return $transitions;
	}//end declaredTransitions()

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
	 */
	private static function stepsRefusals(string $key, mixed $steps): array {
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
	}//end stepsRefusals()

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

	/**
	 * Refusals about `inputs` and `when`.
	 *
	 * @param ObjectActionEntry $action The declared action.
	 *
	 * @return list<string> The refusals.
	 */
	private static function inputRefusals(ObjectActionEntry $action): array {
		$definition = $action->definition;
		$refusals   = [];
		if (array_key_exists('inputs', $definition) === true && self::isObjectSchema(inputs: $definition['inputs']) === false) {
			$refusals[] = sprintf('Action "%s": "inputs" must be a JSON Schema of type "object".', $action->key);
		}

		if (array_key_exists('when', $definition) === true && (new FlowExpression())->isValid(logic: $definition['when']) === false) {
			$refusals[] = sprintf('Action "%s": "when" is not valid JSONLogic.', $action->key);
		}

		return $refusals;
	}//end inputRefusals()

	/**
	 * Whether a value is a JSON Schema of type object.
	 *
	 * @param mixed $inputs The declared inputs.
	 *
	 * @return bool True when it is.
	 */
	private static function isObjectSchema(mixed $inputs): bool {
		if (is_array($inputs) === false || ($inputs['type'] ?? null) !== 'object') {
			return false;
		}

		return (array_key_exists('properties', $inputs) === false || is_array($inputs['properties']) === true);
	}//end isObjectSchema()

	/**
	 * Refusals about `surfaces`.
	 *
	 * @param ObjectActionEntry $action The declared action.
	 *
	 * @return list<string> The refusals.
	 */
	private static function surfaceRefusals(ObjectActionEntry $action): array {
		$surfaces = ($action->definition['surfaces'] ?? ObjectActionDefinition::DEFAULT_SURFACES);
		if (is_array($surfaces) === false || array_diff(array_map('strval', $surfaces), ObjectActionDefinition::SURFACES) !== []) {
			return [sprintf('Action "%s": "surfaces" may only name %s.', $action->key, implode(', ', ObjectActionDefinition::SURFACES))];
		}

		$inputs = ($action->definition['inputs'] ?? null);
		if (in_array('bulk', $surfaces, true) === true
			&& ObjectActionInputSchema::anyProperty(inputs: $inputs, test: ObjectActionInputSchema::defaultsFromObject(...)) === true
		) {
			return [sprintf('Action "%s": an input defaults from "@object", so the action cannot be offered on "bulk".', $action->key)];
		}

		return [];
	}//end surfaceRefusals()

	/**
	 * Refusals about `mode` and `next`.
	 *
	 * @param ObjectActionEntry $action The declared action.
	 *
	 * @return list<string> The refusals.
	 */
	private static function modeRefusals(ObjectActionEntry $action): array {
		$mode     = ($action->definition['mode'] ?? 'sync');
		$refusals = [];
		if (in_array($mode, ObjectActionDefinition::MODES, true) === false) {
			$refusals[] = sprintf('Action "%s": "mode" must be "sync" or "async".', $action->key);
		} else if ($mode === 'async') {
			$refusals = self::asyncRefusals(action: $action);
		}

		if (array_key_exists('next', $action->definition) === true && in_array($action->definition['next'], FlowNextHint::HINTS, true) === false) {
			$refusals[] = sprintf('Action "%s": "next" must be one of %s.', $action->key, implode(', ', FlowNextHint::HINTS));
		}

		return $refusals;
	}//end modeRefusals()

	/**
	 * The refusals an action declared `async` earns.
	 *
	 * The entry declares at most one body here, so a `transition` key is its body.
	 *
	 * @param ObjectActionEntry $action The declared action.
	 *
	 * @return list<string> The refusals.
	 */
	private static function asyncRefusals(ObjectActionEntry $action): array {
		if (array_key_exists(ObjectActionDefinition::KIND_TRANSITION, $action->definition) === true) {
			return [sprintf('Action "%s": a transition is one write and always runs sync.', $action->key)];
		}

		$inputs = ($action->definition['inputs'] ?? null);
		if (ObjectActionInputSchema::anyProperty(inputs: $inputs, test: ObjectActionInputSchema::isWriteOnly(...)) === true) {
			return [sprintf('Action "%s": a writeOnly input is never stored, so the action cannot run async.', $action->key)];
		}

		return [];
	}//end asyncRefusals()
}//end class
