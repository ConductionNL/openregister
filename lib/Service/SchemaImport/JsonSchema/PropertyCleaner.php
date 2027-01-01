<?php

/**
 * OpenRegister Schema Import — removes the annotation keys the register does not use and reports them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\JsonSchema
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

namespace OCA\OpenRegister\Service\SchemaImport\JsonSchema;

/**
 * Cleans resolved properties and collects one drop-report entry per dropped keyword.
 *
 * A nested `required` name list becomes `required: true` on each named child, because the register
 * keeps `required` as a flag per property and the parent's own flag would overwrite a list.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class PropertyCleaner {

	/**
	 * The keywords the register has no use for; each one dropped is listed in the warnings.
	 *
	 * @var array<int, string>
	 */
	public const DROPPED = ['$schema', '$id', 'example', 'readOnly', 'writeOnly', 'deprecated', 'xml', 'externalDocs', 'discriminator'];

	/**
	 * One entry per dropped keyword, with its path.
	 *
	 * @var array<int, array<string, string>>
	 */
	public array $warnings = [];

	/**
	 * Clean every top-level property, flagging the ones the schema requires.
	 *
	 * @param array<string, mixed> $properties The resolved properties.
	 * @param array<int, mixed>    $required   The required property names.
	 *
	 * @return array<string, mixed> The cleaned properties.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function all(array $properties, array $required): array {
		$names = array_map('strval', $required);
		foreach ($properties as $name => $property) {
			$cleaned = $this->clean(property: (array) $property, path: 'properties.'.$name);
			$properties[$name] = $this->flagged(property: $cleaned, required: in_array((string) $name, $names, true));
		}

		return $properties;
	}//end all()

	/**
	 * One property without the dropped keywords, its items and children cleaned too.
	 *
	 * @param array<string, mixed> $property The resolved property, possibly an object or an array of objects.
	 * @param string               $path     The property path, for the drop report.
	 *
	 * @return array<string, mixed> The property.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function clean(array $property, string $path): array {
		$property = $this->withoutDropped(property: $property, path: $path);
		if (is_array($property['items'] ?? null) === true) {
			$property['items'] = $this->clean(property: $property['items'], path: $path.'.items');
		}

		if (is_array($property['properties'] ?? null) === true) {
			$property = $this->withChildren(property: $property, path: $path);
		}

		return $property;
	}//end clean()

	/**
	 * Remove the dropped keywords and list each one.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param string               $path     The property path.
	 *
	 * @return array<string, mixed> The property.
	 */
	private function withoutDropped(array $property, string $path): array {
		foreach (self::DROPPED as $keyword) {
			if (array_key_exists($keyword, $property) === true) {
				$this->warnings[] = ['code' => 'keyword_dropped', 'path' => $path.'.'.$keyword, 'message' => sprintf('keyword "%s" dropped', $keyword)];
				unset($property[$keyword]);
			}
		}

		return $property;
	}//end withoutDropped()

	/**
	 * Clean the children of an object property and turn its `required` list into flags on them.
	 *
	 * @param array<string, mixed> $property An object property with `properties`.
	 * @param string               $path     The property path.
	 *
	 * @return array<string, mixed> The property.
	 */
	private function withChildren(array $property, string $path): array {
		$names = array_map('strval', (array) ($property['required'] ?? []));
		unset($property['required']);
		foreach ($property['properties'] as $name => $child) {
			$cleaned = $this->clean(property: (array) $child, path: $path.'.properties.'.$name);
			$property['properties'][$name] = $this->flagged(property: $cleaned, required: in_array((string) $name, $names, true));
		}

		return $property;
	}//end withChildren()

	/**
	 * The property with `required: true` when it is required.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param bool                 $required Whether the document lists it as required.
	 *
	 * @return array<string, mixed> The property.
	 */
	private function flagged(array $property, bool $required): array {
		if ($required === true) {
			$property['required'] = true;
		}

		return $property;
	}//end flagged()

}//end class
