<?php

/**
 * What is wrong with a schema's expiry block, as messages a schema author can act on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

/**
 * Checks the action, the kept properties and the per-object action field of an expiry block.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final class ExpiryDeclarationFaults {

	/**
	 * What is wrong with an expiry block, as messages; an empty list when it is valid or absent.
	 *
	 * @param mixed                $block      The block as written (null when absent).
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string> The faults.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function of(mixed $block, array $properties): array {
		if ($block === null) {
			return [];
		}

		if (is_array($block) === false) {
			return ['expiry must be an object with an action.'];
		}

		return array_merge(
			$this->actionFaults(action: ($block['action'] ?? null)),
			$this->keepFaults(keep: ($block['keep'] ?? []), properties: $properties),
			$this->actionFieldFaults(field: ($block['actionField'] ?? null), properties: $properties)
		);
	}//end of()

	/**
	 * Faults of the action.
	 *
	 * @param mixed $action The action as written.
	 *
	 * @return array<int, string>
	 */
	private function actionFaults(mixed $action): array {
		if (is_string($action) === true && in_array($action, ExpiryDeclaration::ACTIONS, true) === true) {
			return [];
		}

		return [
			sprintf(
				'expiry.action "%s" is not allowed; use one of: %s.',
				$this->describe(value: $action),
				implode(', ', ExpiryDeclaration::ACTIONS)
			),
		];
	}//end actionFaults()

	/**
	 * Faults of the kept-properties list.
	 *
	 * @param mixed                $keep       The list as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function keepFaults(mixed $keep, array $properties): array {
		if (is_array($keep) === false || array_is_list($keep) === false) {
			return ['expiry.keep must be a list of property names.'];
		}

		$faults = [];
		foreach ($keep as $name) {
			if ($this->isProperty(name: $name, properties: $properties) === false) {
				$faults[] = sprintf('expiry.keep names "%s", which is not a property of this schema.', $this->describe(value: $name));
			}
		}

		return $faults;
	}//end keepFaults()

	/**
	 * Faults of the per-object action field.
	 *
	 * @param mixed                $field      The field as written (null when absent).
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function actionFieldFaults(mixed $field, array $properties): array {
		if ($field === null) {
			return [];
		}

		if ($this->isProperty(name: $field, properties: $properties) === false) {
			return [sprintf('expiry.actionField names "%s", which is not a property of this schema.', $this->describe(value: $field))];
		}

		return [];
	}//end actionFieldFaults()

	/**
	 * Whether a written name is a property of the schema.
	 *
	 * @param mixed                $name       The name as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return bool
	 */
	private function isProperty(mixed $name, array $properties): bool {
		return is_string($name) === true && array_key_exists($name, $properties) === true;
	}//end isProperty()

	/**
	 * A written value as text for a message: itself when scalar, else its type.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function describe(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return gettype($value);
	}//end describe()
}//end class
