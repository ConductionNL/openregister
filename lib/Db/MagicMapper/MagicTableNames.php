<?php

/**
 * Magic table names
 *
 * The catalog query that lists magic tables per database platform, and the
 * register/schema pairs those table names encode. Pure functions, split out of
 * MagicStatisticsHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Lists magic tables and reads the register/schema pair from a table name.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
 */
final class MagicTableNames {

	/**
	 * The information_schema query listing magic mapper tables on this platform.
	 *
	 * @param string   $platform The database platform class.
	 * @param int|null $schemaId Only the tables of this schema (an integer, so safe to inline), or every magic table.
	 *
	 * @return string The SQL.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public static function listSql(string $platform, ?int $schemaId): string {
		$pattern = self::tablePattern(schemaId: $schemaId);
		if (stripos($platform, 'Sqlite') !== false) {
			// SQLite has no information_schema; it lists its tables in sqlite_master and
			// needs the escape character named. Without this branch every caller on SQLite
			// (the scheduled-notification sweep among them) saw no magic table at all.
			return "SELECT name AS table_name FROM sqlite_master
                        WHERE type = 'table'
                        AND name LIKE '" . $pattern . "' ESCAPE '\\'";
		}

		return self::catalogTablesSql(platform: $platform, pattern: $pattern);
	}//end listSql()

	/**
	 * The LIKE pattern for magic table names, of one schema or of all.
	 *
	 * `\_` is a literal underscore in LIKE on PostgreSQL and MySQL/MariaDB (SQLite: with ESCAPE).
	 *
	 * @param int|null $schemaId Only the tables of this schema, or every magic table.
	 *
	 * @return string
	 */
	private static function tablePattern(?int $schemaId): string {
		$pattern = '*PREFIX*openregister_table_%';
		if ($schemaId !== null) {
			$pattern .= '\\_' . $schemaId;
		}

		return $pattern;
	}//end tablePattern()

	/**
	 * The information_schema query for PostgreSQL or MySQL/MariaDB.
	 *
	 * @param string $platform The database platform class.
	 * @param string $pattern  The LIKE pattern.
	 *
	 * @return string The SQL.
	 */
	private static function catalogTablesSql(string $platform, string $pattern): string {
		if (stripos($platform, 'PostgreSQL') !== false) {
			return "SELECT table_name FROM information_schema.tables
                        WHERE table_schema = current_schema()
                        AND table_name LIKE '" . $pattern . "'";
		}

		return "SELECT table_name FROM information_schema.tables
                    WHERE table_schema = DATABASE()
                    AND table_name LIKE '" . $pattern . "'";
	}//end catalogTablesSql()

	/**
	 * A table list's register/schema pairs, and the same pairs by register id.
	 *
	 * @param array<int, string> $tables The magic table names, prefix stripped.
	 *
	 * @return array{tables: array, pairs: array<array{registerId: int, schemaId: int}>, byRegister: array<int, array>}
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public static function indexOf(array $tables): array {
		$pairs      = [];
		$byRegister = [];
		foreach ($tables as $tableName) {
			$pair = self::pairOf(tableName: $tableName);
			if ($pair !== null) {
				$pairs[] = $pair;
				$byRegister[$pair['registerId']][] = $pair;
			}
		}

		return ['tables' => $tables, 'pairs' => $pairs, 'byRegister' => $byRegister];
	}//end indexOf()

	/**
	 * The register and schema ids a magic table is named after, or null for another name.
	 *
	 * Table names are like "openregister_table_{registerId}_{schemaId}" (prefix already stripped).
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array{registerId: int, schemaId: int}|null
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public static function pairOf(string $tableName): ?array {
		if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $tableName, $matches) !== 1) {
			return null;
		}

		return ['registerId' => (int)$matches[1], 'schemaId' => (int)$matches[2]];
	}//end pairOf()
}//end class
