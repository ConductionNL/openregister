<?php

/**
 * The fields a schema declares, as an object-write step's sync rules read them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The declared and the readOnly property names of a schema.
 *
 * A schema that declares no properties is open: every field counts as declared.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
 */
final class ObjectWriteSchemaFields {

	/**
	 * The declared property names, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $declared = [];

	/**
	 * The readOnly property names, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $readOnly = [];

	/**
	 * The declared default values, by property name.
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults = [];

	/**
	 * The property names typed array or object, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $structured = [];

	/**
	 * Read the names from a schema's properties.
	 *
	 * @param array $properties The schema's properties, keyed by name.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
	 */
	public function __construct(array $properties = []) {
		foreach ($properties as $name => $property) {
			$this->declared[(string)$name] = true;
			$this->read(name: (string)$name, property: $property);
			$this->readType(name: (string)$name, property: $property);
		}
	}//end __construct()

	/**
	 * Note one property's readOnly flag and default.
	 *
	 * @param string $name     The property name.
	 * @param mixed  $property The property definition.
	 *
	 * @return void
	 */
	private function read(string $name, mixed $property): void {
		if (is_array($property) === false) {
			return;
		}

		if (($property['readOnly'] ?? false) === true) {
			$this->readOnly[$name] = true;
		}

		if (array_key_exists('default', $property) === true) {
			$this->defaults[$name] = $property['default'];
		}
	}//end read()

	/**
	 * Note whether a property is typed array or object.
	 *
	 * @param string $name     The property name.
	 * @param mixed  $property The property definition.
	 *
	 * @return void
	 */
	private function readType(string $name, mixed $property): void {
		if (is_array($property) === true && in_array(($property['type'] ?? null), ['array', 'object'], true) === true) {
			$this->structured[$name] = true;
		}
	}//end readType()

	/**
	 * The value the store keeps for a written one: the schema's default in place of an empty value,
	 * and the decoded list or object in place of a JSON string for an array or object property.
	 *
	 * @param string $name  The field name.
	 * @param mixed  $value The written value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
	 */
	public function stored(string $name, mixed $value): mixed {
		if (($value === null || $value === '' || $value === []) && array_key_exists($name, $this->defaults) === true) {
			return $this->defaults[$name];
		}

		return $this->decoded(name: $name, value: $value);
	}//end stored()

	/**
	 * The list or object a JSON string encodes, for an array or object property; any other value as it is.
	 *
	 * @param string $name  The field name.
	 * @param mixed  $value The written value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
	 */
	private function decoded(string $name, mixed $value): mixed {
		if (isset($this->structured[$name]) === false || is_string($value) === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (is_array($decoded) === false) {
			return $value;
		}

		return $decoded;
	}//end decoded()

	/**
	 * Whether the schema declares a field; an open schema declares every field.
	 *
	 * @param string $name The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
	 */
	public function declares(string $name): bool {
		return $this->declared === [] || isset($this->declared[$name]) === true;
	}//end declares()

	/**
	 * Whether the schema marks a field readOnly.
	 *
	 * @param string $name The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-keep-can-hold-every-field-the-mapping-does-not-own-req-fesr-018
	 */
	public function isReadOnly(string $name): bool {
		return isset($this->readOnly[$name]) === true;
	}//end isReadOnly()
}//end class
