<?php

/**
 * JsonLdPropertyTerm: the context term of one schema property.
 *
 * The term's `@id` is the explicit mapping, else the property's fragment term; relations coerce to `@id` and dates to their xsd type.
 * Split out of JsonLdContextService, which delegates to it.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * Building one property's JSON-LD context term.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdPropertyTerm {

	/**
	 * The context term of a property: a plain IRI, or an expanded term with a `@type` coercion.
	 *
	 * @param mixed                $mappedIri  An explicit vocabulary IRI, or null.
	 * @param string               $fallback   The fragment term of the property in the context document.
	 * @param array<string, mixed> $definition The JSON-Schema property definition.
	 *
	 * @return array<string, mixed>|string The term definition (string IRI, or expanded term definition).
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public static function build(mixed $mappedIri, string $fallback, array $definition): array|string {
		$id = $fallback;
		if (is_string($mappedIri) === true && $mappedIri !== '') {
			$id = $mappedIri;
		}

		$coercion = self::coercionForDefinition(definition: $definition);

		// Plain string term when there is no datatype/node coercion.
		if ($coercion === null) {
			return $id;
		}

		return [
			'@id' => $id,
			'@type' => $coercion,
		];
	}//end build()

	/**
	 * Map a JSON-Schema property definition to a JSON-LD `@type` coercion.
	 *
	 * - relation properties (object/array with `$ref`, or `format: uri`) →
	 *   `@id` (node reference)
	 * - `format: date` → `xsd:date`
	 * - `format: date-time` → `xsd:dateTime`
	 * - everything else → null (no coercion)
	 *
	 * @param array<string, mixed> $definition The JSON-Schema property definition.
	 *
	 * @return string|null The coercion value, or null when none applies.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRelationProperties is a stateless reader of property definitions; there is nothing to inject.
	 */
	private static function coercionForDefinition(array $definition): ?string {
		if (JsonLdRelationProperties::isRelation(definition: $definition) === true) {
			return '@id';
		}

		return match ($definition['format'] ?? null) {
			'uri', 'uri-reference' => '@id',
			'date' => 'xsd:date',
			'date-time' => 'xsd:dateTime',
			default => null,
		};
	}//end coercionForDefinition()
}//end class
