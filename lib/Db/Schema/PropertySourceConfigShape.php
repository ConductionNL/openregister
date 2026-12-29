<?php

/**
 * PropertySourceConfigShape: a property source's empty config answers as an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-vocabulaire/spec.md#requirement-a-property-may-declare-where-its-values-come-from-req-voc-030
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use stdClass;

/**
 * Gives an empty `x-openregister-property-source.config` back as `{}`, not `[]`.
 *
 * The properties column is JSON read with `json_decode(..., true)`, and a
 * request body is decoded the same way, so `"config": {}` arrives as an empty
 * PHP array and would be written out as `"config": []`. The config is an
 * object by declaration (PropertySourceDeclaration refuses anything else), so
 * a client reading the schema back must see an object. Only that one key is
 * reshaped; a non-empty config already encodes as an object.
 *
 * @spec openspec/specs/schema-vocabulaire/spec.md#requirement-a-property-may-declare-where-its-values-come-from-req-voc-030
 */
final class PropertySourceConfigShape {

	/**
	 * The annotation, as PropertySourceDeclaration::ANNOTATION names it (kept
	 * literal so the Db layer does not reach into the Service layer).
	 */
	private const ANNOTATION = 'x-openregister-property-source';

	/**
	 * The properties with every empty property-source config as an object.
	 *
	 * @param array<mixed> $properties The schema's properties.
	 *
	 * @return array<mixed>
	 *
	 * @spec openspec/specs/schema-vocabulaire/spec.md#requirement-a-property-may-declare-where-its-values-come-from-req-voc-030
	 */
	public function forOutput(array $properties): array {
		foreach ($properties as $name => $property) {
			if (is_array($property) === true) {
				$properties[$name] = $this->shapedProperty(property: $property);
			}
		}

		return $properties;
	}//end forOutput()

	/**
	 * One property, its nested properties and its items.
	 *
	 * @param array<mixed> $property The property.
	 *
	 * @return array<mixed>
	 */
	private function shapedProperty(array $property): array {
		$property = self::withObjectConfig(property: $property);
		if (is_array($property['properties'] ?? null) === true) {
			$property['properties'] = $this->forOutput(properties: $property['properties']);
		}

		if (is_array($property['items'] ?? null) === true) {
			$property['items'] = $this->shapedProperty(property: $property['items']);
		}

		return $property;
	}//end shapedProperty()

	/**
	 * The property with an empty annotation `config` written as an object, not a list.
	 *
	 * @param array<mixed> $property The property.
	 *
	 * @return array<mixed>
	 */
	private static function withObjectConfig(array $property): array {
		$annotation = self::ANNOTATION;
		if (is_array($property[$annotation] ?? null) === true
			&& array_key_exists('config', $property[$annotation]) === true
			&& $property[$annotation]['config'] === []
		) {
			$property[$annotation]['config'] = new stdClass();
		}

		return $property;
	}//end withObjectConfig()
}//end class
