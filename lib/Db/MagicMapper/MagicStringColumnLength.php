<?php

/**
 * The length a string property's column is bounded by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * A string's `maxLength` bounds its column, unless the property is translatable.
 *
 * A translatable property is stored as its language map, `{"nl": "…", "en": "…"}`,
 * which is longer than any one of its texts, so its `maxLength` bounds each text
 * and never the column. As a VARCHAR of the maxLength, a 30-character case type
 * short name refused its own Dutch text of 23 characters on MySQL and MariaDB
 * ("Data too long for column").
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicStringColumnLength {
	/**
	 * The length the column is bounded by, or null for an unbounded column.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return mixed The property's maxLength, or null when it is translatable or has none.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function forProperty(array $propertyConfig): mixed {
		if (($propertyConfig['translatable'] ?? false) === true) {
			return null;
		}

		return $propertyConfig['maxLength'] ?? null;
	}//end forProperty()
}//end class
