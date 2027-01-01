<?php

/**
 * OpenRegister UpsertColumnTarget
 *
 * The facts one bulk upsert statement varies on when it compares a column:
 * the platform, the table and whether a stored slug is frozen.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Names a column's stored value and its incoming value in one upsert statement.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */
final class UpsertColumnTarget {

	/**
	 * The statement's facts.
	 *
	 * @param string|null $postgresTable The table name on PostgreSQL (`ON CONFLICT`), null on MySQL/MariaDB.
	 * @param bool        $freezeSlug    Whether a stored `_slug` is kept and only an empty one filled.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The slug fact the one statement varies on.
	 */
	public function __construct(
		private readonly ?string $postgresTable,
		private readonly bool $freezeSlug
	) {
	}//end __construct()

	/**
	 * Whether the statement is PostgreSQL's `ON CONFLICT`.
	 *
	 * @return bool True on PostgreSQL, false on MySQL/MariaDB.
	 */
	public function isPostgres(): bool {
		return $this->postgresTable !== null;
	}//end isPostgres()

	/**
	 * The stored value of a column.
	 *
	 * @param string $column The column name.
	 *
	 * @return string The quoted column, qualified by the table on PostgreSQL.
	 */
	public function stored(string $column): string {
		if ($this->postgresTable !== null) {
			return "\"{$this->postgresTable}\".\"{$column}\"";
		}

		return "`{$column}`";
	}//end stored()

	/**
	 * The incoming value of a column, as the upsert would write it.
	 *
	 * @param string $column The column name.
	 *
	 * @return string The incoming value; a frozen `_slug` keeps a stored, non-empty slug.
	 */
	public function fresh(string $column): string {
		$fresh = "VALUES(`{$column}`)";
		if ($this->postgresTable !== null) {
			$fresh = "EXCLUDED.\"{$column}\"";
		}

		if ($column === '_slug' && $this->freezeSlug === true) {
			return "COALESCE(NULLIF({$this->stored(column: $column)}, ''), {$fresh})";
		}

		return $fresh;
	}//end fresh()
}//end class
