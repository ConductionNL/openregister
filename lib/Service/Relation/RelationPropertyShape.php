<?php

/**
 * Reads a property's relation declaration and whether it references other objects.
 *
 * Split out of RelationAnnotationValidator, which holds the validation services; these two reads need only the
 * property definition, so the relation type resolver, the organisation annotation and the retention validator
 * reach them statically, as with the other stateless helpers listed in phpmd.xml.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

/**
 * Stateless reads of a property definition's relation shape.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class RelationPropertyShape {
	/**
	 * Read the relation annotation off a property, at either position.
	 *
	 * An array-valued reference puts `$ref` and `inversedBy` on `items`, so a
	 * reader that only looks at the property root leaves every array relation
	 * unvalidated and unlabelled, which is the common shape rather than the
	 * exotic one. The property root wins when both carry one.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return mixed The declaration, or null when there is none.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public static function declarationOf(mixed $property): mixed {
		$property = self::objectAsArray(value: $property);
		if (is_array($property) === false) {
			return null;
		}

		$declaration = ($property[RelationAnnotationValidator::PROPERTY_ANNOTATION] ?? null);
		if ($declaration === null) {
			$items = self::objectAsArray(value: ($property['items'] ?? null));
			if (is_array($items) === true) {
				$declaration = ($items[RelationAnnotationValidator::PROPERTY_ANNOTATION] ?? null);
			}
		}

		return self::objectAsArray(value: $declaration);
	}//end declarationOf()

	/**
	 * Whether a property holds a reference at all, at either position.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return boolean True when the property carries `$ref` or `inversedBy`.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public static function isReferenceProperty(mixed $property): bool {
		$property = self::objectAsArray(value: $property);
		if (is_array($property) === false) {
			return false;
		}

		if (self::holdsReference(node: $property) === true) {
			return true;
		}

		$items = self::objectAsArray(value: ($property['items'] ?? null));
		return is_array($items) === true && self::holdsReference(node: $items) === true;
	}//end isReferenceProperty()

	/**
	 * Whether one level of a property definition carries `$ref` or `inversedBy`.
	 *
	 * @param array<mixed> $node The property root or its `items`.
	 *
	 * @return boolean True when it does.
	 */
	private static function holdsReference(array $node): bool {
		return isset($node['$ref']) === true || isset($node['inversedBy']) === true;
	}//end holdsReference()

	/**
	 * A decoded JSON object as an array; any other value as it is.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private static function objectAsArray(mixed $value): mixed {
		if (is_object($value) === true) {
			return (array)$value;
		}

		return $value;
	}//end objectAsArray()
}//end class
