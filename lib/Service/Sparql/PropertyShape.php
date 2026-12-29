<?php

/**
 * OpenRegister PropertyShape
 *
 * A property's JSON Schema definition and the schema its relations point to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

/**
 * A property's JSON Schema definition, with the register and schema its
 * relation values point to when the predicate map knows them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */
final class PropertyShape {

	/**
	 * Describe a property.
	 *
	 * @param array<string, mixed> $definition     The JSON Schema definition.
	 * @param SchemaRef|null       $relationTarget Where a relation's objects live, when known.
	 */
	public function __construct(
		public readonly array $definition,
		public readonly ?SchemaRef $relationTarget=null,
	) {
	}//end __construct()

	/**
	 * The same property seen through its `items` definition, for the elements of an array.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function items(): self {
		$items = ($this->definition['items'] ?? []);
		if (is_array($items) === false) {
			$items = [];
		}

		return new self(definition: $items, relationTarget: $this->relationTarget);
	}//end items()

	/**
	 * A definition key, or null when it is absent.
	 *
	 * @param string $key The key (`type`, `format` ...).
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function get(string $key): mixed {
		return ($this->definition[$key] ?? null);
	}//end get()

	/**
	 * Whether the property is a relation to another object (`$ref` or `objectConfiguration`).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function isRelation(): bool {
		return isset($this->definition['$ref']) === true || isset($this->definition['objectConfiguration']) === true;
	}//end isRelation()

	/**
	 * Whether the property holds one text per language.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function isTranslatable(): bool {
		return ($this->definition['translatable'] ?? false) === true;
	}//end isTranslatable()
}//end class
