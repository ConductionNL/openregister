<?php

/**
 * The names of the object index: its table, its app config keys and the magic table name it is keyed by.
 *
 * Split out of ObjectIndexMapper (openregister#16979) so code that only needs a name does not depend on the mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The object index table name, its app config keys, and the ids in a magic table name.
 */
final class ObjectIndexNames {
	/**
	 * The index table, unprefixed.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_object_index';

	/**
	 * App config key: '1' once every magic table is in the index.
	 *
	 * @var string
	 */
	public const COMPLETE_KEY = 'object_index_complete';

	/**
	 * App config key: '0' makes reads ignore the index (operator switch).
	 *
	 * @var string
	 */
	public const READS_KEY = 'object_index_reads';

	/**
	 * App config key: the last magic table the running backfill finished.
	 *
	 * @var string
	 */
	public const CURSOR_KEY = 'object_index_backfill_cursor';

	/**
	 * The register and schema ids a magic table is named after, or null for any other name.
	 *
	 * @param string $tableName The unprefixed table name.
	 *
	 * @return array{0: int, 1: int}|null The register id and the schema id.
	 */
	public static function tableIds(string $tableName): ?array {
		if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName, $matches) !== 1) {
			return null;
		}

		return [(int)$matches[1], (int)$matches[2]];
	}//end tableIds()
}//end class
