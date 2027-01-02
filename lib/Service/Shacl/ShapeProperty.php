<?php

/**
 * OpenRegister ShapeProperty
 *
 * One property of a shape level, with the term IRI its path takes.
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
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;
namespace OCA\OpenRegister\Service\Shacl;

/**
 * One JSON Schema property that has a term in the context: its name, its path
 * IRI, its definition and the level it sits on.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeProperty {

	/**
	 * Constructor.
	 *
	 * @param string               $name     The property name.
	 * @param string               $path     The property's term IRI.
	 * @param array<string, mixed> $property The JSON Schema property.
	 * @param ShapePropertyScope   $scope    The level it sits on.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $path,
		public readonly array $property,
		public readonly ShapePropertyScope $scope,
	) {
	}//end __construct()

	/**
	 * The mapping input for the property.
	 *
	 * @return PropertyShapeInput The input.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function input(): PropertyShapeInput {
		return $this->scope->input(name: $this->name, property: $this->property);
	}//end input()

	/**
	 * Whether the property is a nested object with its own properties.
	 *
	 * @return bool True for `type: object` with a `properties` map.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function isNestedObject(): bool {
		return (($this->property['type'] ?? null) === 'object' && is_array($this->property['properties'] ?? null) === true);
	}//end isNestedObject()
}//end class
