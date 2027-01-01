<?php

/**
 * TranslatableValueMatch: an exact filter on a translatable property, matching a stored language map.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The SQL of `property = value` on a translatable property's column.
 *
 * A translatable property's column holds a language map (`{"nl":"Basis"}`) on
 * rows saved since translations arrived and a plain string on older rows, so
 * a bare `=` finds only the older rows. The match also accepts a map holding
 * the value in any of its languages: the value's JSON string token right after
 * a key's colon. Inside a JSON string every quote is escaped, so the token
 * `:"value"` occurs only as a whole value, never as part of another value or
 * as a key. Both spellings a writer may use are matched (with and without a
 * space after the colon, unicode and slashes escaped or not).
 *
 * The comparison stays a LIKE on the column text, so it needs no JSON cast
 * that a plain value starting with a brace could make fail.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-search-must-support-cross-language-and-language-specific-queries
 */
final class TranslatableValueMatch {

	/**
	 * The platform family, from the class name of the database platform.
	 *
	 * @var string
	 */
	private readonly string $platform;

	/**
	 * Constructor.
	 *
	 * @param object $databasePlatform A Doctrine platform, from IDBConnection or a DBAL connection.
	 */
	public function __construct(object $databasePlatform) {
		$class    = $databasePlatform::class;
		$platform = 'mysql';
		if (stripos($class, 'PostgreSQL') !== false) {
			$platform = 'postgres';
		}

		if (stripos($class, 'Sqlite') !== false) {
			$platform = 'sqlite';
		}

		$this->platform = $platform;
	}//end __construct()

	/**
	 * The LIKE patterns of one value inside a stored language map.
	 *
	 * @param string $value The value filtered on.
	 *
	 * @return list<string> The patterns, to bind or quote; distinct.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-search-must-support-cross-language-and-language-specific-queries
	 */
	public function patterns(string $value): array {
		$patterns = [];
		foreach (self::tokens(value: $value) as $token) {
			foreach ([':', ': '] as $separator) {
				$patterns[] = '{%' . addcslashes($separator . $token, '\\%_') . '%';
			}
		}

		return array_values(array_unique($patterns));
	}//end patterns()

	/**
	 * The value as JSON, escaped and unescaped, without duplicates.
	 *
	 * @param string $value The value filtered on.
	 *
	 * @return list<string> The distinct JSON tokens.
	 */
	private static function tokens(string $value): array {
		$tokens = [];
		foreach ([0, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES] as $flags) {
			$token = json_encode($value, $flags);
			if (is_string($token) === true) {
				$tokens[] = $token;
			}
		}

		return array_values(array_unique($tokens));
	}//end tokens()

	/**
	 * The whole condition: the plain equality, or the value in a stored map.
	 *
	 * @param string                         $column      The column reference, already qualified or quoted.
	 * @param string                         $equalitySql The plain `column = value` condition.
	 * @param array<int, string|\Stringable> $patternSqls The patterns as SQL (placeholders or quoted literals).
	 *
	 * @return string The SQL condition.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-search-must-support-cross-language-and-language-specific-queries
	 */
	public function conditionSql(string $column, string $equalitySql, array $patternSqls): string {
		$conditions = [$equalitySql];
		foreach ($patternSqls as $patternSql) {
			$conditions[] = $this->likeSql(column: $column, patternSql: $patternSql);
		}

		return '(' . implode(' OR ', $conditions) . ')';
	}//end conditionSql()

	/**
	 * One case-sensitive LIKE of the column text, backslash as the escape.
	 *
	 * @param string             $column     The column reference.
	 * @param string|\Stringable $patternSql The pattern as SQL.
	 *
	 * @return string The SQL condition.
	 */
	private function likeSql(string $column, string|\Stringable $patternSql): string {
		if ($this->platform === 'postgres') {
			return "CAST({$column} AS TEXT) LIKE {$patternSql}";
		}

		if ($this->platform === 'sqlite') {
			// SQLite has no default LIKE escape character, so name it.
			return "CAST({$column} AS TEXT) LIKE {$patternSql} ESCAPE '\\'";
		}

		return "CAST({$column} AS CHAR) LIKE {$patternSql}";
	}//end likeSql()
}//end class
