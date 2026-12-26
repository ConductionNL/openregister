<?php
/**
 * SchemaCompositionInterface: the allOf, oneOf and anyOf composition of a Schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The allOf, oneOf and anyOf composition of a Schema; split out of SchemaInterface so
 * callers depend on 6 methods, not 59.
 */
interface SchemaCompositionInterface {

	/**
	 * Get the array of schema references that this schema must validate against (allOf)
	 *
	 * The instance must validate against ALL schemas in the array.
	 * This implements JSON Schema 'allOf' for multiple inheritance/composition.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	public function getAllOf(): ?array;

	/**
	 * Set the array of schema references that this schema must validate against (allOf)
	 *
	 * The instance must validate against ALL schemas in the array.
	 * Only additional constraints are allowed (Liskov Substitution Principle).
	 * Metadata (title, description, order) can be overridden.
	 *
	 * @param array|null $allOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	public function setAllOf(?array $allOf): void;

	/**
	 * Get the array of schema references where instance must validate against exactly one (oneOf)
	 *
	 * The instance must validate against EXACTLY ONE schema in the array.
	 * This implements JSON Schema 'oneOf' for mutually exclusive options.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	public function getOneOf(): ?array;

	/**
	 * Set the array of schema references where instance must validate against exactly one (oneOf)
	 *
	 * The instance must validate against EXACTLY ONE schema in the array.
	 * This implements JSON Schema 'oneOf' for mutually exclusive options.
	 *
	 * @param array|null $oneOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	public function setOneOf(?array $oneOf): void;

	/**
	 * Get the array of schema references where instance must validate against at least one (anyOf)
	 *
	 * The instance must validate against AT LEAST ONE schema in the array.
	 * This implements JSON Schema 'anyOf' for flexible composition.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	public function getAnyOf(): ?array;

	/**
	 * Set the array of schema references where instance must validate against at least one (anyOf)
	 *
	 * The instance must validate against AT LEAST ONE schema in the array.
	 * This implements JSON Schema 'anyOf' for flexible composition.
	 *
	 * @param array|null $anyOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	public function setAnyOf(?array $anyOf): void;
}
