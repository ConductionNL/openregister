<?php

/**
 * MagicIntegerColumn: the integer column type a schema `integer` property gets.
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
 * Picks `smallint`, `integer` or `bigint` from an integer property's declared range.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicIntegerColumn {
	/**
	 * The integer type that fits a property's declared range.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return string `smallint`, `integer` or `bigint`.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function type(array $propertyConfig): string {
		$maximum = $propertyConfig['maximum'] ?? null;
		if ($maximum === null) {
			return 'integer';
		}

		if ($maximum > 2147483647) {
			return 'bigint';
		}

		if (($propertyConfig['minimum'] ?? -1) >= 0 && $maximum <= 65535) {
			return 'smallint';
		}

		return 'integer';
	}//end type()
}//end class
