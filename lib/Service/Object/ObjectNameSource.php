<?php

/**
 * The name source of an object: the register and schema its name read rule lives on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Builds the "<registerId>:<schemaId>" source string, split out of CacheHandler so that
 * callers that only need the string do not reach into the cache service by class name.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
final class ObjectNameSource {
	/**
	 * The name source of an object: "<registerId>:<schemaId>", the table its read rule lives on.
	 *
	 * @param mixed $register The object's register id
	 * @param mixed $schema The object's schema id
	 *
	 * @return string|null The source, or null when either id is missing or not numeric
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	public static function of(mixed $register, mixed $schema): ?string {
		if (is_numeric($register) === false || is_numeric($schema) === false) {
			return null;
		}

		return (int)$register . ':' . (int)$schema;
	}//end of()
}//end class
