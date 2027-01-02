<?php

/**
 * OpenRegister ShapePropertyScope
 *
 * What a run of property shapes reads: the required names, the derived context
 * and the relation classes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * The scope of one level of property shapes: the schema, or a nested object.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapePropertyScope {
	/**
	 * The scope.
	 *
	 * @param array<mixed>          $required        The names this level requires.
	 * @param array<string, mixed>  $context         The schema's derived JSON-LD context.
	 * @param array<string, string> $relationClasses The target class IRI per relation property, where known.
	 * @param array<mixed>          $properties      The JSON Schema properties of this level.
	 */
	public function __construct(
		public readonly array $required,
		public readonly array $context,
		public readonly array $relationClasses=[],
		public readonly array $properties=[],
	) {
	}//end __construct()

	/**
	 * The scope of a nested object's own properties, in the same context.
	 *
	 * @param array<string, mixed> $property The nested object property.
	 *
	 * @return ShapePropertyScope The nested scope.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function nested(array $property): ShapePropertyScope {
		$required = ($property['required'] ?? []);
		if (is_array($required) === false) {
			$required = [];
		}

		return new ShapePropertyScope(required: $required, context: $this->context, properties: ($property['properties'] ?? []));
	}//end nested()

	/**
	 * The property definitions of this level, leaving out any entry that is not a map.
	 *
	 * @return array<array-key, array<string, mixed>> The definitions by property name.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function definitions(): array {
		return array_filter($this->properties, 'is_array');
	}//end definitions()

	/**
	 * The mapping input for one property of this level.
	 *
	 * @param string               $name     The property name.
	 * @param array<string, mixed> $property The JSON Schema property.
	 *
	 * @return PropertyShapeInput The input.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function input(string $name, array $property): PropertyShapeInput {
		return new PropertyShapeInput(
			property: $property,
			required: in_array($name, $this->required, true),
			relationClass: ($this->relationClasses[$name] ?? null)
		);
	}//end input()
}//end class
