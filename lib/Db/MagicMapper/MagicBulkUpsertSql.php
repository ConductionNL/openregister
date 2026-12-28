<?php

/**
 * OpenRegister MagicBulkUpsertSql
 *
 * The per-column pieces of the bulk upsert statement that depend on the
 * platform and on managed object slugs (#4037), kept out of MagicBulkHandler so
 * they can be asserted without a database.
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

use OCA\OpenRegister\Db\Schema;

/**
 * Builds the `ON DUPLICATE KEY UPDATE` / `ON CONFLICT DO UPDATE` assignment of one column.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
 */
class MagicBulkUpsertSql {

	/**
	 * Whether a schema has opted into managed object slugs (`objectSlugField`).
	 *
	 * Mirrors ObjectSlugHandler::isManaged(); the bulk writer only needs the fact.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when `objectSlugField` is a non-empty string.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	public static function hasManagedSlugs(Schema $schema): bool {
		$field = ($schema->getConfiguration() ?? [])['objectSlugField'] ?? null;
		return is_string($field) === true && trim($field) !== '';
	}//end hasManagedSlugs()

	/**
	 * The value of a row's `_slug` column for a schema without managed slugs.
	 *
	 * The `@self` slug, else the top-level `slug` property, else null.
	 *
	 * @param array<string, mixed> $selfData The object's `@self` metadata.
	 * @param array<string, mixed> $object   The raw object payload.
	 *
	 * @return mixed The slug, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	public static function rowSlug(array $selfData, array $object): mixed {
		return ($selfData['slug'] ?? $object['slug'] ?? null);
	}//end rowSlug()

	/**
	 * The value of a row's `_slug` column for a schema with managed slugs.
	 *
	 * The slug decision is final, including an explicit null: falling back to a
	 * top-level `slug` property would undo a collision (#4037). Only an object
	 * without a decided slug falls back as rowSlug() does.
	 *
	 * @param array<string, mixed> $selfData The object's `@self` metadata.
	 * @param array<string, mixed> $object   The raw object payload.
	 *
	 * @return mixed The slug, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	public static function managedRowSlug(array $selfData, array $object): mixed {
		if (array_key_exists('slug', $selfData) === true) {
			return $selfData['slug'];
		}

		return self::rowSlug(selfData: $selfData, object: $object);
	}//end managedRowSlug()

	/**
	 * The assignment that updates one column when the row already exists.
	 *
	 * A managed `_slug` column takes frozenSlugClause() instead.
	 *
	 * @param string $column     The column name.
	 * @param bool   $isPostgres True for `ON CONFLICT`, false for MySQL/MariaDB.
	 *
	 * @return string The assignment, e.g. "`_title` = VALUES(`_title`)".
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The platform fact the one statement varies on.
	 */
	public static function updateClause(string $column, bool $isPostgres): string {
		if ($column === '_updated') {
			return self::touchClause(isPostgres: $isPostgres);
		}

		if ($isPostgres === true) {
			return "\"{$column}\" = EXCLUDED.\"{$column}\"";
		}

		return "`{$column}` = VALUES(`{$column}`)";
	}//end updateClause()

	/**
	 * The assignment that stamps `_updated` with the time of the write.
	 *
	 * @param bool $isPostgres True for `ON CONFLICT`, false for MySQL/MariaDB.
	 *
	 * @return string The assignment.
	 */
	private static function touchClause(bool $isPostgres): string {
		if ($isPostgres === true) {
			return '"_updated" = NOW()';
		}

		return '`_updated` = NOW()';
	}//end touchClause()

	/**
	 * The MySQL/MariaDB `_updated` assignment that only stamps a row a write changes.
	 *
	 * It must come first in the update list: MySQL evaluates the assignments in
	 * order, so a later one would compare against values already overwritten.
	 *
	 * @param string $changed The predicate of changedPredicate(), or '' when nothing is compared.
	 *
	 * @return string The assignment.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
	 */
	public static function conditionalTouchClause(string $changed): string {
		if ($changed === '') {
			return self::touchClause(isPostgres: false);
		}

		return "`_updated` = IF({$changed}, NOW(), `_updated`)";
	}//end conditionalTouchClause()

	/**
	 * The predicate that is true when the incoming row differs from the stored one.
	 *
	 * Compares every column the upsert would overwrite. On PostgreSQL it is the
	 * `ON CONFLICT DO UPDATE ... WHERE` condition, so an identical row is not
	 * rewritten at all and keeps its `_updated`; values are compared as text
	 * because a `json` column has no equality operator. On MySQL/MariaDB it
	 * guards the `_updated` stamp (an identical row is then not written either).
	 *
	 * @param array<int, string> $columns       The overwritten columns (not `_updated`).
	 * @param bool               $isPostgres    True for `ON CONFLICT`, false for MySQL/MariaDB.
	 * @param string             $fullTableName The table name, qualifying the stored value on PostgreSQL.
	 * @param bool               $freezeSlug    Whether `_slug` takes frozenSlugClause().
	 *
	 * @return string The predicate, or '' when there is no column to compare.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The platform and slug facts the one statement varies on.
	 */
	public static function changedPredicate(array $columns, bool $isPostgres, string $fullTableName, bool $freezeSlug): string {
		$parts = [];
		foreach ($columns as $column) {
			$parts[] = self::columnChanged(column: $column, isPostgres: $isPostgres, fullTableName: $fullTableName, freezeSlug: $freezeSlug);
		}

		if ($parts === []) {
			return '';
		}

		return '(' . implode(' OR ', $parts) . ')';
	}//end changedPredicate()

	/**
	 * Whether one column's stored value would change.
	 *
	 * @param string $column        The column name.
	 * @param bool   $isPostgres    True for `ON CONFLICT`, false for MySQL/MariaDB.
	 * @param string $fullTableName The table name, qualifying the stored value on PostgreSQL.
	 * @param bool   $freezeSlug    Whether `_slug` takes frozenSlugClause().
	 *
	 * @return string The condition.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The platform and slug facts the one statement varies on.
	 */
	private static function columnChanged(string $column, bool $isPostgres, string $fullTableName, bool $freezeSlug): string {
		$frozen = ($column === '_slug' && $freezeSlug === true);
		if ($isPostgres === true) {
			return self::postgresColumnChanged(column: $column, fullTableName: $fullTableName, frozen: $frozen);
		}

		$incoming = "VALUES(`{$column}`)";
		if ($frozen === true) {
			$incoming = "COALESCE(NULLIF(`_slug`, ''), VALUES(`_slug`))";
		}

		return "NOT (`{$column}` <=> {$incoming})";
	}//end columnChanged()

	/**
	 * Whether one column's stored value would change, on PostgreSQL.
	 *
	 * @param string $column        The column name.
	 * @param string $fullTableName The table name, qualifying the stored value.
	 * @param bool   $frozen        Whether the column is a `_slug` that keeps its stored value.
	 *
	 * @return string The condition.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Whether the slug is frozen is the one fact the condition varies on.
	 */
	private static function postgresColumnChanged(string $column, string $fullTableName, bool $frozen): string {
		$stored   = "\"{$fullTableName}\".\"{$column}\"";
		$incoming = "EXCLUDED.\"{$column}\"";
		if ($frozen === true) {
			$incoming = "COALESCE(NULLIF({$stored}, ''), EXCLUDED.\"_slug\")";
		}

		return "({$stored})::text IS DISTINCT FROM ({$incoming})::text";
	}//end postgresColumnChanged()

	/**
	 * The `_slug` assignment that keeps a stored slug and only fills an empty one.
	 *
	 * With managed slugs a stored slug is frozen (#4037): the slug decision
	 * already keeps it, and this guard also covers a row whose slug was written
	 * between that decision and the upsert.
	 *
	 * @param bool   $isPostgres    True for `ON CONFLICT`, false for MySQL/MariaDB.
	 * @param string $fullTableName The table name, qualifying the stored value on PostgreSQL.
	 *
	 * @return string The assignment.
	 */
	public static function frozenSlugClause(bool $isPostgres, string $fullTableName): string {
		if ($isPostgres === true) {
			return "\"_slug\" = COALESCE(NULLIF(\"{$fullTableName}\".\"_slug\", ''), EXCLUDED.\"_slug\")";
		}

		return '`_slug` = COALESCE(NULLIF(`_slug`, \'\'), VALUES(`_slug`))';
	}//end frozenSlugClause()
}//end class
