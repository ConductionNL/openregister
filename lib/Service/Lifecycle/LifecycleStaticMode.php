<?php

/**
 * OpenRegister LifecycleStaticMode
 *
 * The static mode of a lifecycle: the actions its declared `transitions` map offers and the move it applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use RuntimeException;

/**
 * The static `transitions` map of a lifecycle: which actions leave the current state, and the move one makes.
 *
 * TransitionEngine hands it the static map whenever one is declared, since a static map wins over the
 * delegating modes. The move refuses an undeclared action and one that does not leave the current state,
 * merges the accepted inputs before the lifecycle field flips (so the status write always wins and both land
 * in the same save), saves as the acting user and announces the move.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleStaticMode {

	/**
	 * Constructor.
	 *
	 * @param LifecycleActionWords $words    The reader's language and an action's label and description.
	 * @param TransitionInputs     $inputs   Publishes a transition's inputs and merges the accepted ones.
	 * @param TransitionSave       $save     Saves the transitioned data as the acting user.
	 * @param Closure              $announce Announces a committed move: fn(ObjectEntity, TransitionMove): void.
	 * @param Closure              $loadSchema  The object's schema, or null: fn(ObjectEntity): ?Schema.
	 * @param StringTypedValuesRestorerInterface|null $stringTypes Puts decoded string-typed values back as text.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LifecycleActionWords $words,
		private readonly TransitionInputs $inputs,
		private readonly TransitionSave $save,
		private readonly Closure $announce,
		private readonly Closure $loadSchema,
		private readonly ?StringTypedValuesRestorerInterface $stringTypes=null
	) {
	}//end __construct()

	/**
	 * The actions whose `from` includes the current state, each with its target, guard, words and inputs.
	 *
	 * @param array<string, mixed> $transitions The declared static transition map.
	 * @param string               $current     The object's current lifecycle value.
	 *
	 * @return list<array<string, mixed>> One entry per available action, in declaration order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	public function actions(array $transitions, string $current): array {
		$language  = $this->words->language();
		$available = [];
		foreach ($transitions as $action => $spec) {
			if (is_array($spec) === false || in_array($current, (array)($spec['from'] ?? []), true) === false) {
				continue;
			}

			$available[] = ['action' => (string)$action] + $this->item(spec: $spec, language: $language);
		}

		return $available;
	}//end actions()

	/**
	 * The published inputs of a declared static transition, or null when the map does not declare the action.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param string               $action     The action name.
	 *
	 * @return list<array<string, mixed>>|null The inputs in the contract's shape, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	public function declaredInputs(array $annotation, string $action): ?array {
		$spec = ((array)($annotation['transitions'] ?? []))[$action] ?? null;
		if (is_array($spec) === false) {
			return null;
		}

		return $this->inputs->publish(inputs: (array)($spec['inputs'] ?? []));
	}//end declaredInputs()

	/**
	 * The values of a payload a transition's declared inputs accept.
	 *
	 * @param list<array<string, mixed>> $inputs The transition's declared inputs.
	 * @param array<string, mixed>       $data   The caller's payload.
	 * @param string                     $action The action, for the refusal message.
	 *
	 * @return array<string, mixed> The accepted field => value pairs.
	 *
	 * @throws InvalidTransitionInputException When the payload holds an undeclared key or misses a required one.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function acceptInputs(array $inputs, array $data, string $action): array {
		return $this->inputs->accept(inputs: $inputs, submission: new TransitionSubmission(action: $action, data: $data));
	}//end acceptInputs()

	/**
	 * Apply the declared static transition: write its target state, save, and announce the move.
	 *
	 * @param TransitionRun $run The object, the action, its payload and path, and the lifecycle annotation.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws RuntimeException When the action is undeclared or not allowed from the current state.
	 * @throws InvalidTransitionInputException When the payload holds a key the transition's inputs do not name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function apply(TransitionRun $run): ObjectEntity {
		$spec = self::declared(run: $run);
		// Read before the save, so `from` is the object's state as the caller saw it.
		$move = new TransitionMove(action: $run->request->action, from: $run->currentState(), to: (string)($spec['to'] ?? ''));

		$saved = $this->save->save(
			request: $run->request,
			objectData: $this->withStringTypesRestored(run: $run, objectData: $this->moveData(run: $run, spec: $spec))
		);
		($this->announce)($saved, $move);

		return $saved;
	}//end apply()

	/**
	 * The object data the move saves: the object as read, the accepted inputs, then the lifecycle field.
	 *
	 * @param TransitionRun        $run  The object, the action and its payload, and the annotation.
	 * @param array<string, mixed> $spec The declared static transition.
	 *
	 * @return array<string, mixed> The data to save, before the string-typed values are restored.
	 *
	 * @throws InvalidTransitionInputException When the payload holds a key the transition's inputs do not name.
	 */
	private function moveData(TransitionRun $run, array $spec): array {
		$request    = $run->request;
		$objectData = $this->inputs->mergeInto(
			objectData: $request->object->getObject(),
			bounded: new BoundedSubmission(
				inputs: (array)($spec['inputs'] ?? []),
				submission: new TransitionSubmission(action: $request->action, data: $request->data)
			)
		);

		$objectData[$run->field()] = (string)($spec['to'] ?? '');

		return $objectData;
	}//end moveData()

	/**
	 * The object data with the string-typed values the read decoded put back as text.
	 *
	 * The magic-table read decodes a `type: string` value that holds a JSON array or
	 * object (Core's SchemaTypeConverter::convertString()), so a transition that saved the
	 * object as read fed that array to validation, which refused the whole transition
	 * ("should be type 'string or null' but is 'object'"). This is the rule the PATCH
	 * path applies (ObjectService::patchedBody()): only keys the transition did not
	 * write are restored, so an input the caller sent keeps its own validation.
	 * Without a schema (or without the restorer) the data is left as it is, and the refusal stays loud.
	 *
	 * @param TransitionRun        $run        The transition: its object as read, the caller's inputs and the lifecycle field.
	 * @param array<string, mixed> $objectData The data about to be saved.
	 *
	 * @return array<string, mixed> The data to save.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function withStringTypesRestored(TransitionRun $run, array $objectData): array {
		$schema = ($this->loadSchema)($run->request->object);
		if ($schema === null || $this->stringTypes === null) {
			return $objectData;
		}

		// The keys this transition writes: the caller's inputs and the lifecycle field.
		$touched = array_merge((array)$run->request->data, [$run->field() => true]);

		return $this->stringTypes->restoreStringTypedValues(
			data: $objectData,
			properties: array_diff_key($schema->getProperties(), $touched)
		);
	}//end withStringTypesRestored()


	/**
	 * The declared static transition for the action, refused when the map does not declare it or the object's
	 * current state is not one it leaves from.
	 *
	 * @param TransitionRun $run The object, the requested action and the lifecycle annotation.
	 *
	 * @return array<string, mixed> The transition's declaration.
	 *
	 * @throws RuntimeException When the action is undeclared or not allowed from the current state.
	 */
	private static function declared(TransitionRun $run): array {
		$transitions = (array)($run->annotation['transitions'] ?? []);
		$action      = $run->request->action;
		if (isset($transitions[$action]) === false || is_array($transitions[$action]) === false) {
			throw new RuntimeException(sprintf('Transition "%s" is not declared on this schema.', $action));
		}

		$current = $run->currentState();
		if (in_array($current, (array)($transitions[$action]['from'] ?? []), true) === false) {
			throw new RuntimeException(sprintf('Transition "%s" is not allowed from current state "%s".', $action, $current));
		}

		return $transitions[$action];
	}//end declared()

	/**
	 * One available action's entry: its target, its guard, the schema's own words for it, and its inputs.
	 *
	 * @param array<string, mixed> $spec     The declared static transition.
	 * @param string               $language The reader's language.
	 *
	 * @return array<string, mixed> The entry without its action key.
	 */
	private function item(array $spec, string $language): array {
		$item = [
			'to'          => (string)($spec['to'] ?? ''),
			'requires'    => $this->requires(spec: $spec),
			'description' => $this->words->description(spec: $spec, language: $language),
			'inputs'      => $this->inputs->publish(inputs: (array)($spec['inputs'] ?? [])),
		];

		// The schema's own words for the action ("Take up", "Close"): the menu shows this, never the action key.
		$label = $this->words->label(spec: $spec, language: $language);
		if ($label !== '') {
			$item['label'] = $label;
		}

		return $item;
	}//end item()

	/**
	 * The guard a declared static transition names, as a string, or null when it names none.
	 *
	 * @param array<string, mixed> $spec The declared static transition.
	 *
	 * @return string|null The guard, or null.
	 */
	private function requires(array $spec): ?string {
		if (isset($spec['requires']) === false) {
			return null;
		}

		return (string)$spec['requires'];
	}//end requires()
}//end class
