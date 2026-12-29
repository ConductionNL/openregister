<?php

/**
 * OpenRegister TransitionDeclaredInputs
 *
 * The `inputs` a lifecycle transition declares: what a client is told the
 * transition asks for, and what the write path accepts from its payload.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Exception\InvalidTransitionInputException;

/**
 * The declared `inputs` of a transition, published and accepted in one place.
 *
 * The published shape (`[{field, required, label?, options?}]`) and the
 * allowlist the write path applies both start from the same normalisation,
 * {@see normaliseDeclaredInputs()}, so what a client is told a transition
 * accepts is exactly what the write path accepts. All three lifecycle modes
 * (static, graph and provider) read their published inputs from here, so
 * the shape a client reads cannot drift per mode.
 *
 * Taken out of TransitionEngine, which keeps its public
 * `resolveTransitionInputs()` and `declaredInputs()` and delegates here.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
 */
final class TransitionDeclaredInputs {
	/**
	 * The path rules of the `inputs` allowlist.
	 *
	 * @var TransitionInputPaths
	 */
	private readonly TransitionInputPaths $paths;

	/**
	 * Constructor.
	 *
	 * @param TransitionInputPaths|null $paths The path rules; a fresh set when none is given.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function __construct(?TransitionInputPaths $paths=null) {
		$this->paths = ($paths ?? new TransitionInputPaths());
	}//end __construct()

	/**
	 * Accept a submission against the declared `inputs` and merge it into the object's data.
	 *
	 * @param array<string, mixed> $objectData The object's stored data, which the accepted values go into.
	 * @param array<int, mixed>    $inputs     The transition's declared `inputs` list.
	 * @param TransitionSubmission $submission The action (named in each refusal) and the caller-supplied payload.
	 *
	 * @return array<string, mixed> The object data with the accepted values in.
	 *
	 * @throws InvalidTransitionInputException When the payload is refused by the allowlist.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function merged(array $objectData, array $inputs, TransitionSubmission $submission): array {
		return $this->paths->merge(
			objectData: $objectData,
			accepted: $this->acceptInputs(inputs: $inputs, submission: $submission),
			declared: $this->normaliseDeclaredInputs(inputs: $inputs)
		);
	}//end merged()

	/**
	 * The response shape of a declared `inputs` list: `[{field, required}]`,
	 * plus `label` and `options` on an input that declares them.
	 *
	 * Runs the declaration through the SAME normalisation the allowlist uses,
	 * so what a client is told the transition accepts is exactly what the
	 * write path will accept; a malformed entry the allowlist skips is not
	 * published either.
	 *
	 * `label` and `options` only say how to ASK for the value: the words to
	 * put beside the field, and the values to pick from instead of typing
	 * one. They change nothing the allowlist accepts. The value is still
	 * validated by whoever writes it (the save path, or the provider), so an
	 * input that offers choices never becomes a second authority on them.
	 * Both keys are absent on an input that declares neither, so the shape
	 * of an existing declaration is unchanged.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}> In declaration order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function publishedInputs(array $inputs): array {
		$asked     = $this->inputPresentation(inputs: $inputs);
		$published = [];
		foreach ($this->offeredInputs(inputs: $inputs) as $field => $required) {
			$published[] = array_merge(
				[
					'field' => (string)$field,
					'required' => $required,
				],
				($asked[(string)$field] ?? [])
			);
		}

		return $published;
	}//end publishedInputs()

	/**
	 * The declared inputs the available-actions response offers, with whether each is required.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, bool> Field name to required, in declaration order, without the unoffered ones.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function offeredInputs(array $inputs): array {
		$unoffered = $this->unofferedInputs(inputs: $inputs);
		$offered   = [];
		foreach ($this->normaliseDeclaredInputs(inputs: $inputs) as $field => $required) {
			if (isset($unoffered[(string)$field]) === false) {
				$offered[$field] = $required;
			}
		}

		return $offered;
	}//end offeredInputs()

	/**
	 * The declared inputs a move accepts but the available actions do not ask for (`offer: false`).
	 *
	 * Such a field is still accepted on the move; a list reader is not asked
	 * for it. A later declaration of the same field replaces an earlier one.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, true> The unoffered fields.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function unofferedInputs(array $inputs): array {
		$unoffered = [];
		foreach ($inputs as $input) {
			if (self::declaresField(input: $input) === false) {
				continue;
			}

			$field = (string)$input['field'];
			unset($unoffered[$field]);
			if (($input['offer'] ?? true) === false) {
				$unoffered[$field] = true;
			}
		}

		return $unoffered;
	}//end unofferedInputs()

	/**
	 * How each declared input asks for its value: its `label` and `options`.
	 *
	 * Keyed by field name, and a later declaration of the same field replaces
	 * an earlier one, which is how {@see normaliseDeclaredInputs()} treats the
	 * `required` flag of a repeated field too.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, array{label?: string, options?: list<array{value: string, label: string}>}> The presentation per field.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function inputPresentation(array $inputs): array {
		$presentation = [];
		foreach ($inputs as $input) {
			if (self::declaresField(input: $input) === false) {
				continue;
			}

			$presentation[(string)$input['field']] = $this->askedFor(input: $input);
		}

		return $presentation;
	}//end inputPresentation()

	/**
	 * Whether a declared input is an entry naming a field.
	 *
	 * @param mixed $input The declared input.
	 *
	 * @return bool True when it names a field.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function declaresField(mixed $input): bool {
		return is_array($input) === true && (string)($input['field'] ?? '') !== '';
	}//end declaresField()

	/**
	 * How one input asks for its value: a trimmed non-blank `label`, and its usable `options`.
	 *
	 * @param array<string, mixed> $input The declared input.
	 *
	 * @return array{label?: string, options?: list<array{value: string, label: string}>} The presentation.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function askedFor(array $input): array {
		$asked = [];
		$label = ($input['label'] ?? null);
		if (is_string($label) === true && trim($label) !== '') {
			$asked['label'] = trim($label);
		}

		$options = $this->publishedOptions(options: ($input['options'] ?? null));
		if ($options !== []) {
			$asked['options'] = $options;
		}

		return $asked;
	}//end askedFor()

	/**
	 * The choices an input offers, as `[{value, label}]`.
	 *
	 * An option without a usable value is dropped rather than published: a
	 * choice that cannot be sent is not a choice. An option without a label
	 * is labelled by its value, so nothing renders blank.
	 *
	 * @param mixed $options The declared `options`, whatever was spelled.
	 *
	 * @return list<array{value: string, label: string}> The usable options, in declaration order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishedOptions(mixed $options): array {
		if (is_array($options) === false) {
			return [];
		}

		$published = [];
		foreach ($options as $option) {
			$entry = self::publishedOption(option: $option);
			if ($entry !== null) {
				$published[] = $entry;
			}
		}

		return $published;
	}//end publishedOptions()

	/**
	 * One published option, or null when the option has no usable value.
	 *
	 * @param mixed $option A declared option.
	 *
	 * @return array{value: mixed, label: mixed}|null The option's value and label.
	 */
	private static function publishedOption(mixed $option): ?array {
		$value = self::optionValue(option: $option);
		if ($value === null) {
			return null;
		}

		return [
			'value' => $value,
			'label' => self::optionLabel(option: $option, value: $value),
		];
	}//end publishedOption()

	/**
	 * An option's value as a string, or null when it has no usable (non-blank string or int) value.
	 *
	 * @param mixed $option The declared option.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionValue(mixed $option): string|null {
		$value = null;
		if (is_array($option) === true) {
			$value = ($option['value'] ?? null);
		}

		if ((is_string($value) === false && is_int($value) === false) || trim((string)$value) === '') {
			return null;
		}

		return (string)$value;
	}//end optionValue()

	/**
	 * An option's trimmed label, labelled by its value when it has none.
	 *
	 * @param mixed  $option The declared option, an array once it has a value.
	 * @param string $value  The option's value.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionLabel(mixed $option, string $value): string {
		$label = ($option['label'] ?? null);
		if (is_string($label) === false || trim($label) === '') {
			$label = $value;
		}

		return trim($label);
	}//end optionLabel()

	/**
	 * Validate a submission against a transition's declared `inputs` allowlist.
	 *
	 * The body of {@see resolveTransitionInputs()}, which keeps its signature
	 * for the task form and delegates here.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 * @param TransitionSubmission $submission The action (named in each refusal) and the caller-supplied payload.
	 *
	 * @return array<string, mixed> The accepted field => value pairs to merge into the write.
	 *
	 * @throws InvalidTransitionInputException When the payload contains an undeclared
	 *                          key, or a `required` input is absent or empty-string.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function acceptInputs(array $inputs, TransitionSubmission $submission): array {
		$action = $submission->action;
		$data = $this->paths->unfold(data: $submission->data);
		$declared = $this->normaliseDeclaredInputs(inputs: $inputs);

		// Reject any payload key the transition does not declare. A declared
		// field may be a path (`parent.child`): its parent is then accepted,
		// holding only its declared children.
		$unknown = $this->paths->undeclared(declared: $declared, data: $data);
		self::refuseInputFields(action: $action, refusal: 'does not accept input field(s)', fields: $unknown);

		// Reject when a required input is absent or empty-string.
		$missing = $this->collectMissingRequiredInputs(declared: $declared, data: $data);
		self::refuseInputFields(action: $action, refusal: 'is missing required input field(s)', fields: $missing);

		// Everything present is declared — merge it all.
		return $data;
	}//end acceptInputs()

	/**
	 * Refuse a transition's payload naming the fields at fault, when there are any.
	 *
	 * @param string       $action  The transition, named in the refusal.
	 * @param string       $refusal What is wrong with the fields.
	 * @param list<string> $fields  The fields at fault; none means no refusal.
	 *
	 * @return void
	 *
	 * @throws InvalidTransitionInputException When there are fields at fault.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	private static function refuseInputFields(string $action, string $refusal, array $fields): void {
		if ($fields === []) {
			return;
		}

		throw new InvalidTransitionInputException(
			message: sprintf('Transition "%s" %s: %s.', $action, $refusal, '"'.implode('", "', $fields).'"'),
			fields: $fields
		);
	}//end refuseInputFields()

	/**
	 * Collect the declared `required` inputs a payload fails to satisfy.
	 *
	 * A required input counts as missing when the payload omits the key entirely
	 * or supplies an empty string. Extracted from {@see resolveTransitionInputs()}
	 * so each rejection (undeclared keys, missing required) reads as one guard.
	 *
	 * @param array<string, bool> $declared Map of declared field name to its `required` flag.
	 * @param array<string, mixed> $data The caller-supplied payload.
	 *
	 * @return array<int, string> The missing required field names, empty when satisfied.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function collectMissingRequiredInputs(array $declared, array $data): array {
		return $this->paths->missing(declared: $declared, data: $data);
	}//end collectMissingRequiredInputs()

	/**
	 * Normalise a transition's `inputs` declaration into fieldName => required.
	 *
	 * Malformed entries (non-arrays, or entries without a `field` name) are
	 * skipped rather than fatal: a broken declaration must not take the whole
	 * transition down, it simply allowlists nothing.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, bool> Map of declared field name to its `required` flag.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function normaliseDeclaredInputs(array $inputs): array {
		$declared = [];
		foreach ($inputs as $input) {
			if (is_array($input) === false) {
				continue;
			}

			$fieldName = (string)($input['field'] ?? '');
			if ($fieldName === '') {
				continue;
			}

			$declared[$fieldName] = (bool)($input['required'] ?? false);
		}

		return $declared;
	}//end normaliseDeclaredInputs()
}//end class
