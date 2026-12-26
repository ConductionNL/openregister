<?php

/**
 * OpenRegister JSON-LD relation properties
 *
 * Tells which schema properties are relations to another register object:
 * the context coerces them to `@id`, and the serializer renders their local
 * UUIDs as the related thing IRI.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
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

namespace OCA\OpenRegister\Service\JsonLd;

use OCA\OpenRegister\Db\Schema;

/**
 * Stateless reading of relation properties from a schema's property definitions.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
final class JsonLdRelationProperties {

	/**
	 * The names of a schema's relation properties, in property order.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The relation property names.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public static function of(Schema $schema): array {
		$names = [];
		foreach (($schema->getProperties() ?? []) as $name => $definition) {
			if (is_string($name) === true && $name !== '' && self::isRelation(definition: self::definition(definition: $definition)) === true) {
				$names[] = $name;
			}
		}

		return $names;
	}//end of()

	/**
	 * A property definition as an array; anything else counts as an empty definition.
	 *
	 * @param mixed $definition The property definition from the schema.
	 *
	 * @return array<mixed> The definition, or [] when it is not an array.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public static function definition(mixed $definition): array {
		if (is_array($definition) === false) {
			return [];
		}

		return $definition;
	}//end definition()

	/**
	 * Whether a JSON-Schema property definition is a relation to another
	 * register object: it, or its `items`, carries a `$ref` or an `objectConfiguration`.
	 *
	 * @param array<mixed> $definition The JSON-Schema property definition.
	 *
	 * @return bool True when the property references another object.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public static function isRelation(array $definition): bool {
		if (self::carriesReference(definition: $definition) === true) {
			return true;
		}

		$items = ($definition['items'] ?? null);
		return is_array($items) === true && self::carriesReference(definition: $items) === true;
	}//end isRelation()

	/**
	 * Whether a definition carries a `$ref` or an `objectConfiguration`.
	 *
	 * @param array<mixed> $definition The definition (or its `items`).
	 *
	 * @return bool True when it references another object.
	 */
	private static function carriesReference(array $definition): bool {
		return isset($definition['$ref']) === true || isset($definition['objectConfiguration']) === true;
	}//end carriesReference()
}//end class
