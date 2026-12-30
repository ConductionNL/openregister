<?php

/**
 * MagicSearchTables: the fixed name lists the magic search reads.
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
 * The name lists of MagicSearchHandler, kept in magic-search-tables.json beside this class.
 *
 * - `reservedParams`: the reserved underscore query parameters (pagination, sorting,
 *   lenses and internal flags), never property filters. The draft and preserved lens
 *   parameters are added by MagicSearchHandler from their own classes.
 * - `sortableMetadataColumns`: metadata columns a search may order by under their own name.
 * - `rowMetadataKinds`: the metadata columns a row sets on its entity, in the order they
 *   are set, with how each is stored: `scalar`, `datetime`, `deleted` (the deleted marker),
 *   `float`, or JSON whose fallback is an empty array (`json`) or null (`json-or-null`).
 *   `quality` is the data-quality assessment the on-save listener writes; without it a
 *   list read drops `@self.quality`. `status` is the lifecycle status; without it every
 *   listed draft reads as an ordinary object and the draft sweep finds none.
 * - `metadataPathRoots`: the metadata columns a filter may address by a nested path.
 * - `metadataColumns`: every metadata column a magic table holds, by column name.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicSearchTables {
	/**
	 * The lists, read once per process.
	 *
	 * @var array<string, array<int|string, mixed>>|null
	 */
	private static ?array $tables = null;

	/**
	 * One list from magic-search-tables.json.
	 *
	 * @param string $name The list: reservedParams, sortableMetadataColumns, rowMetadataKinds,
	 *                     metadataPathRoots or metadataColumns.
	 *
	 * @return array<int|string, mixed> The list as the file holds it.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public static function get(string $name): array {
		if (self::$tables === null) {
			self::$tables = json_decode((string) file_get_contents(__DIR__ . '/magic-search-tables.json'), true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$tables[$name];
	}//end get()
}//end class
