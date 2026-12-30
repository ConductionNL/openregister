<?php

/**
 * Property Read Type
 *
 * The type a magic-table read converts a property column by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;

/**
 * Maps a property definition to the schema type `SchemaTypeConverterInterface::convertValue()` takes.
 *
 * A declared type is used as it is. An untyped property (no type, no format) reads as `UNTYPED`
 * from its JSON column. A definition that is not an array, a property with only a format, and a
 * translatable property (its stored form is a locale map) read as `DECODED_STRING`, which keeps
 * decoding JSON container text.
 */
trait PropertyReadTypeTrait {
	/**
	 * The read type of a property definition.
	 *
	 * @param mixed $definition The property's definition.
	 *
	 * @return mixed The declared type, UNTYPED for an untyped property, or DECODED_STRING.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicSchemaColumns::isUntyped is the one test of an untyped property.
	 */
	private function propertyReadType(mixed $definition): mixed {
		if (is_array($definition) === true && MagicSchemaColumns::isUntyped(propertyConfig: $definition) === true) {
			return SchemaTypeConverterInterface::UNTYPED;
		}

		if (is_array($definition) === false || isset($definition['type']) === false) {
			return SchemaTypeConverterInterface::DECODED_STRING;
		}

		if (($definition['translatable'] ?? false) === true) {
			return SchemaTypeConverterInterface::DECODED_STRING;
		}

		return $definition['type'];
	}//end propertyReadType()
}//end trait
