<?php

/**
 * OpenRegister PropertyShapeInput
 *
 * One JSON Schema property as the shape generator reads it.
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

/**
 * One JSON Schema property, whether the schema requires it, and for a relation
 * the target schema's class IRI when known.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class PropertyShapeInput {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $property      The JSON Schema property.
	 * @param bool                 $required      Whether the schema lists it in `required`.
	 * @param string|null          $relationClass For a relation, the target schema's class IRI when known.
	 */
	public function __construct(
		public readonly array $property,
		public readonly bool $required=false,
		public readonly ?string $relationClass=null,
	) {
	}//end __construct()

	/**
	 * Whether the property is an array.
	 *
	 * @return bool True for `type: array`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function isArray(): bool {
		return (($this->property['type'] ?? null) === 'array');
	}//end isArray()

	/**
	 * The definition of one value: the property itself, or an array's `items`.
	 *
	 * @return array<string, mixed> The value definition, empty for an array without `items`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function value(): array {
		if ($this->isArray() === false) {
			return $this->property;
		}

		if (is_array($this->property['items'] ?? null) === true) {
			return $this->property['items'];
		}

		return [];
	}//end value()

	/**
	 * Whether the value is translatable, on the items or on the property.
	 *
	 * @return bool True when marked `translatable`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function isTranslatable(): bool {
		return (($this->value()['translatable'] ?? $this->property['translatable'] ?? false) === true);
	}//end isTranslatable()
}//end class
