<?php

/**
 * The form of a graph-mode move: what it publishes and which posted values it accepts.
 *
 * GraphMoveCatalogue reads a move's `form` declaration; this class turns a read
 * form into the action's published `inputs` and checks the values a caller
 * posts with the move against it.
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
use RuntimeException;

/**
 * Publishes a graph move's form and checks the values posted to it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class GraphMoveForms {

	/**
	 * A published action with its form: the `form` itself, and its properties as `inputs`.
	 *
	 * An action without a form is answered unchanged, so a graph that declares
	 * none publishes exactly what it did before.
	 *
	 * @param array<string, mixed>                                       $action The published action.
	 * @param array{properties: list<string>, required: list<string>}|null $form   The action's form.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function withForm(array $action, ?array $form): array {
		if ($form === null) {
			return $action;
		}

		$inputs = [];
		foreach ($form['properties'] as $property) {
			$inputs[] = ['field' => $property, 'required' => in_array($property, $form['required'], true)];
		}

		$action['inputs'] = $inputs;
		$action['form'] = $form;
		return $action;
	}//end withForm()

	/**
	 * The posted values a form accepts.
	 *
	 * A key the form does not name is a malformed request; a required value
	 * that is absent or empty refuses the move, naming the property.
	 *
	 * @param array{properties: list<string>, required: list<string>}|null $form   The action's form.
	 * @param array<string, mixed>                                       $data   The posted values.
	 * @param string                                                     $action The action name.
	 *
	 * @return array<string, mixed> The values to write with the move.
	 *
	 * @throws InvalidTransitionInputException When a key is not in the form.
	 * @throws RuntimeException When a required value is missing.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function acceptedValues(?array $form, array $data, string $action): array {
		self::refuseUnknownInput(form: $form, data: $data, action: $action);
		self::refuseMissingInput(form: $form, data: $data, action: $action);

		return $data;
	}//end acceptedValues()

	/**
	 * Refuse posted keys the form does not name.
	 *
	 * @param array|null           $form   The action's form.
	 * @param array<string, mixed> $data   The posted values.
	 * @param string               $action The action.
	 *
	 * @return void
	 *
	 * @throws InvalidTransitionInputException When the data holds a key the form does not name.
	 */
	private static function refuseUnknownInput(?array $form, array $data, string $action): void {
		$unknown = self::unknownKeys(data: $data, properties: ($form['properties'] ?? []));
		if ($unknown !== []) {
			throw new InvalidTransitionInputException(
				message: sprintf('Transition "%s" does not accept input field(s): "%s".', $action, implode('", "', $unknown)),
				fields: $unknown
			);
		}
	}//end refuseUnknownInput()

	/**
	 * Refuse a post that leaves a required form value out.
	 *
	 * @param array|null           $form   The action's form.
	 * @param array<string, mixed> $data   The posted values.
	 * @param string               $action The action.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a required value is missing.
	 */
	private static function refuseMissingInput(?array $form, array $data, string $action): void {
		$missing = self::missingValues(data: $data, required: ($form['required'] ?? []));
		if ($missing !== []) {
			throw new RuntimeException(
				sprintf('Transition "%s" is missing required form value(s): "%s".', $action, implode('", "', $missing))
			);
		}
	}//end refuseMissingInput()

	/**
	 * The posted keys a form does not name.
	 *
	 * @param array<string, mixed> $data       The posted values.
	 * @param list<string>         $properties The form's properties.
	 *
	 * @return list<string>
	 */
	private static function unknownKeys(array $data, array $properties): array {
		return array_values(array_map('strval', array_diff(array_keys($data), $properties)));
	}//end unknownKeys()

	/**
	 * The required properties whose posted value is absent, null or empty.
	 *
	 * @param array<string, mixed> $data     The posted values.
	 * @param list<string>         $required The form's required properties.
	 *
	 * @return list<string>
	 */
	private static function missingValues(array $data, array $required): array {
		return array_values(
			array_filter(
				$required,
				static fn (string $property): bool => array_key_exists($property, $data) === false || $data[$property] === null || $data[$property] === ''
			)
		);
	}//end missingValues()
}//end class
