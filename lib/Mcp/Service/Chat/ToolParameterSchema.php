<?php

/**
 * ToolParameterSchema
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

use LLPhant\Chat\FunctionInfo\Parameter;

/**
 * Turns a tool's JSON-schema parameter definitions into LLPhant parameters.
 *
 * Objects carry their properties as nested parameters, arrays their item
 * type or item properties.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ToolParameterSchema {
	/**
	 * Convert a single JSON-schema property into an LLPhant Parameter.
	 *
	 * LLPhant's formatters require `itemsOrProperties` to be either a STRING
	 * (the element type of an array of scalars) or an array of Parameter
	 * OBJECTS (an object's properties / an array of objects). Passing the raw
	 * JSON-schema `items`/`properties` (associative arrays of schema fragments)
	 * makes FunctionFormatter read `->name` on a string and throw. This builds
	 * the correct shape, recursing one level for nested objects.
	 *
	 * @param string $name The property name.
	 * @param array<string,mixed> $def The JSON-schema fragment for the property.
	 *
	 * @return Parameter
	 */
	private function schemaToParameter(string $name, array $def): Parameter {
		$shape = ['type' => ($def['type'] ?? 'string'), 'description' => ($def['description'] ?? ''), 'itemsOrProperties' => null];
		if ($shape['type'] === 'object') {
			$shape = $this->objectShape(shape: $shape, properties: ($def['properties'] ?? []));
		} elseif ($shape['type'] === 'array') {
			$shape['itemsOrProperties'] = $this->arrayItems(items: ($def['items'] ?? []));
		}

		$enum = ($def['enum'] ?? []);
		$format = ($def['format'] ?? null);
		return new Parameter($name, $shape['type'], $shape['description'], $enum, $format, $shape['itemsOrProperties']);
	}//end schemaToParameter()

	/**
	 * The type, description and properties of an object property.
	 *
	 * A free-form object with no declared sub-properties (e.g. a schema's
	 * `properties` map) becomes a JSON string the model fills: LLPhant
	 * serialises an empty object schema as "properties": [] (a JSON array),
	 * which Ollama rejects with "Value looks like object, but can't find
	 * closing '}'".
	 *
	 * @param array{type: mixed, description: mixed, itemsOrProperties: null} $shape      The property's shape so far.
	 * @param array<string,mixed>                                             $properties The declared sub-properties.
	 *
	 * @return array{type: mixed, description: mixed, itemsOrProperties: Parameter[]|null}
	 */
	private function objectShape(array $shape, array $properties): array {
		$parameters = $this->propertiesToParameters(properties: $properties);
		if (count($parameters) === 0) {
			$description = $this->freeFormObjectDescription(description: $shape['description']);
			return ['type' => 'string', 'description' => $description, 'itemsOrProperties' => null];
		}

		$shape['itemsOrProperties'] = $parameters;
		return $shape;
	}//end objectShape()

	/**
	 * The element of an array property: its scalar type as a string, or the properties of its objects.
	 *
	 * An array of free-form objects gets the same empty-object guard: its elements are strings.
	 *
	 * @param mixed $items The JSON-schema `items` fragment.
	 *
	 * @return string|Parameter[] The element type, or the element's properties.
	 */
	private function arrayItems(mixed $items): string|array {
		$itemType = $this->itemType(items: $items);
		if ($itemType !== 'object') {
			return $itemType;
		}

		$parameters = $this->propertiesToParameters(properties: ($items['properties'] ?? []));
		if (count($parameters) === 0) {
			return 'string';
		}

		return $parameters;
	}//end arrayItems()

	/**
	 * The element type an `items` fragment declares; `string` when it declares none.
	 *
	 * @param mixed $items The JSON-schema `items` fragment.
	 *
	 * @return string The element type.
	 */
	private function itemType(mixed $items): string {
		if (is_array($items) === true && isset($items['type']) === true) {
			return (string)$items['type'];
		}

		return 'string';
	}//end itemType()

	/**
	 * Build the description used when a free-form object (no declared
	 * sub-properties) is represented as a JSON string instead.
	 *
	 * @param string $description Original property description (may be empty).
	 *
	 * @return string Description guiding the model to pass a JSON object.
	 */
	private function freeFormObjectDescription(string $description): string {
		if ($description === '') {
			return 'A JSON object.';
		}

		return ($description . ' (pass as a JSON object).');
	}//end freeFormObjectDescription()

	/**
	 * Convert a JSON-schema `properties` map into an array of Parameter objects.
	 *
	 * @param array<string,mixed> $properties The properties map (name => schema).
	 *
	 * @return Parameter[]
	 */
	private function propertiesToParameters(array $properties): array {
		$out = [];
		foreach ($properties as $propName => $propDef) {
			$out[] = $this->parameterFor(name: $propName, def: $propDef);
		}

		return $out;
	}//end propertiesToParameters()

	/**
	 * One property as a Parameter; a definition that is not an array counts as an empty one.
	 *
	 * @param string|int $name The property name.
	 * @param mixed      $def  The JSON-schema fragment for the property.
	 *
	 * @return Parameter
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function parameterFor(string|int $name, mixed $def): Parameter {
		if (is_array($def) === false) {
			$def = [];
		}

		return $this->schemaToParameter(name: (string)$name, def: $def);
	}//end parameterFor()
}//end class
