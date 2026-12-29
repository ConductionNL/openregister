<?php

/**
 * ScanLifecyclePredicate: the soft-delete and archive defaults of a scan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The default that keeps deleted and archived rows out of a scan.
 *
 * Postgres stores the metadata columns as jsonb; MySQL and SQLite as JSON
 * text, where the empty marker is the string 'null', '' or NULL. Moved out of
 * AggregationRunner so the query plan executor applies the same default.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanLifecyclePredicate {

	/**
	 * The metadata columns whose non-empty value keeps a row out.
	 */
	public const COLUMNS = ['_deleted', '_archived'];

	/**
	 * The predicates for every lifecycle column, in COLUMNS order.
	 *
	 * @param bool $postgres Whether the database is Postgres
	 *
	 * @return array<int, ScanPredicate>
	 */
	public static function all(bool $postgres): array {
		return array_map(
			static fn (string $column): ScanPredicate => self::forColumn(column: $column, postgres: $postgres),
			self::COLUMNS
		);
	}//end all()

	/**
	 * The predicate that one lifecycle column is empty.
	 *
	 * @param string $column   The column
	 * @param bool   $postgres Whether the database is Postgres
	 *
	 * @return ScanPredicate
	 */
	public static function forColumn(string $column, bool $postgres): ScanPredicate {
		if ($postgres === true) {
			return new ScanPredicate(sql: "({$column} IS NULL OR {$column} = 'null'::jsonb)");
		}

		return new ScanPredicate(sql: "({$column} IS NULL OR {$column} = 'null' OR {$column} = '')");
	}//end forColumn()
}//end class
