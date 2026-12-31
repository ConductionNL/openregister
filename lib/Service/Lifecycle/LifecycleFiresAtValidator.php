<?php

/**
 * Shape rules of a transition's `firesAt`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Checks that a transition's `firesAt` names a date property of the schema.
 *
 * Every refusal blocks the save: a `firesAt` that names nothing, or a value
 * that is not a date, arms no timer, so the author would believe the object
 * moves on its own while it never does.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleFiresAtValidator {

	/**
	 * The property formats a `firesAt` may name.
	 *
	 * @var array<int, string>
	 */
	public const DATE_FORMATS = ['date', 'date-time'];

	/**
	 * The codes this validator returns; each refuses the save.
	 *
	 * @var array<int, string>
	 */
	public const CODES = [
		'lifecycle-firesat-malformed',
		'lifecycle-firesat-property-missing',
		'lifecycle-firesat-not-a-date',
		'lifecycle-firesat-with-autowhen',
	];

	/**
	 * Constructor.
	 *
	 * @param array<mixed, mixed> $properties The schema's `properties`, which a `firesAt` must name a date of.
	 */
	public function __construct(private readonly array $properties = []) {
	}//end __construct()

	/**
	 * Check every transition's optional `firesAt` against the schema's properties.
	 *
	 * @param array<mixed, mixed> $transitions The declared transitions, by name.
	 *
	 * @return array<int, array{code: string, message: string}> Errors (empty = valid).
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function validateAll(array $transitions): array {
		$errors = [];
		foreach ($transitions as $action => $spec) {
			if (is_array($spec) === true) {
				$errors = array_merge($errors, $this->validate(spec: $spec, action: (string)$action));
			}
		}

		return $errors;
	}//end validateAll()

	/**
	 * Check one transition's optional `firesAt`.
	 *
	 * @param array<string, mixed> $spec   The transition declaration.
	 * @param string               $action The transition name, for the messages.
	 *
	 * @return array<int, array{code: string, message: string}> Errors (empty = valid).
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function validate(array $spec, string $action): array {
		if (array_key_exists('firesAt', $spec) === false) {
			return [];
		}

		$errors = $this->autoWhenErrors(spec: $spec, action: $action);
		$property = $spec['firesAt'];
		if (is_string($property) === false || trim($property) === '') {
			$message = sprintf('Transition "%s" `firesAt` must name a date property of the schema.', $action);
			return array_merge($errors, [$this->error(code: 'lifecycle-firesat-malformed', message: $message)]);
		}

		return array_merge($errors, $this->propertyErrors(property: $property, action: $action));
	}//end validate()

	/**
	 * The refusal of a `firesAt` beside an `autoWhen`, if the transition declares both.
	 *
	 * @param array<string, mixed> $spec   The transition declaration.
	 * @param string               $action The transition name.
	 *
	 * @return array<int, array{code: string, message: string}> Errors (empty = valid).
	 */
	private function autoWhenErrors(array $spec, string $action): array {
		if (array_key_exists('autoWhen', $spec) === false) {
			return [];
		}

		$template = 'Transition "%s" declares both `firesAt` and `autoWhen`. A transition fires on its own '
			. 'either when a date passes or when a rule holds after a write; declare one of the two.';
		return [$this->error(code: 'lifecycle-firesat-with-autowhen', message: sprintf($template, $action))];
	}//end autoWhenErrors()

	/**
	 * Check that the named property exists and holds a date.
	 *
	 * @param string $property The named property.
	 * @param string $action   The transition name.
	 *
	 * @return array<int, array{code: string, message: string}> Errors (empty = valid).
	 */
	private function propertyErrors(string $property, string $action): array {
		$definition = ($this->properties[$property] ?? null);
		if (is_array($definition) === false) {
			$message = sprintf('Transition "%s" `firesAt` names "%s", which is not declared in `properties`.', $action, $property);
			return [$this->error(code: 'lifecycle-firesat-property-missing', message: $message)];
		}

		$format = ($definition['format'] ?? null);
		if (($definition['type'] ?? 'string') !== 'string' || in_array($format, self::DATE_FORMATS, true) === false) {
			$template = 'Transition "%s" `firesAt` names "%s", which is not a date: declare it as type string '
				. 'with format date or date-time.';
			return [$this->error(code: 'lifecycle-firesat-not-a-date', message: sprintf($template, $action, $property))];
		}

		return [];
	}//end propertyErrors()

	/**
	 * Build one structured error.
	 *
	 * @param string $code    The error code.
	 * @param string $message The message.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private function error(string $code, string $message): array {
		return ['code' => $code, 'message' => $message];
	}//end error()
}//end class
