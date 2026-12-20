<?php

/**
 * The engine-specific spelling of a related-row filter's identifiers and JSON fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;

/**
 * Spells a column name or a JSON field of the object column for Postgres or MariaDB.
 *
 * RelatedRowExistsClause writes the subquery; this class owns the two places
 * where the engines spell the same thing differently and a name is embedded
 * rather than bound.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowSqlSpelling {

	/**
	 * The identifier quote per engine: MariaDB reads a double-quoted name as a string literal.
	 *
	 * @var array<string, string>
	 */
	private const IDENTIFIER_QUOTES = [
		RelatedRowExistsClause::ENGINE_POSTGRES => '"',
		RelatedRowExistsClause::ENGINE_MARIADB  => '`',
	];

	/**
	 * Quote a column name in the engine's own spelling, refusing anything that is not one.
	 *
	 * A magic-table property becomes a bare identifier in the SQL, not a bound
	 * parameter, because no engine accepts a placeholder where a column goes.
	 * So the name is checked rather than escaped: the parser produced it, but
	 * "the parser produced it" is the reasoning behind most injection, and the
	 * check costs nothing. Postgres quotes with double quotes; MariaDB with
	 * backticks, because without ANSI_QUOTES it reads a double-quoted name as a
	 * string literal and the clause fails to parse.
	 *
	 * @param string $name   The column name.
	 * @param string $engine The database engine.
	 *
	 * @return string The quoted name.
	 *
	 * @throws InvalidArgumentException When the name is not a plain identifier, or the engine is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function quoteIdentifier(string $name, string $engine): string {
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*\z/', $name) !== 1) {
			throw new InvalidArgumentException(
				sprintf('\'%s\' is not a column name a related-row filter may reference.', $name)
			);
		}

		$quote = (self::IDENTIFIER_QUOTES[$engine] ?? null);
		if ($quote === null) {
			throw new InvalidArgumentException(
				sprintf('No related-row SQL for engine \'%s\'.', $engine)
			);
		}

		return $quote . $name . $quote;
	}//end quoteIdentifier()

	/**
	 * The objects table's schema column, quoted for the engine.
	 *
	 * @param string $engine The database engine.
	 *
	 * @return string The quoted name.
	 *
	 * @throws InvalidArgumentException When the engine is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function schemaColumn(string $engine): string {
		return $this->quoteIdentifier(name: 'schema', engine: $engine);
	}//end schemaColumn()

	/**
	 * A JSON field of the object column, in the engine's own spelling.
	 *
	 * 🔴 BOTH SPELLINGS RETURN TEXT, and that is deliberate rather than
	 * incidental. Postgres `->` returns json and `->>` returns text; comparing
	 * json to a bound string raises "operator does not exist: json = unknown"
	 * on some casts and, worse, compares the QUOTED form on others, so `"7"`
	 * never equals `7`. MariaDB's `JSON_EXTRACT` keeps the quotes for the same
	 * reason, which is why it is wrapped in `JSON_UNQUOTE`.
	 *
	 * The field name is embedded rather than bound. It is a property name that
	 * came through `RelatedRowFilterParser`, and it is quoted here as a SQL
	 * string literal with the quotes doubled, because neither engine accepts a
	 * placeholder inside a JSON path expression.
	 *
	 * @param string          $engine The database engine.
	 * @param RelatedRowField $field  The row's alias and the property name.
	 *
	 * @return string The SQL expression, yielding text.
	 *
	 * @throws InvalidArgumentException When the engine is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function jsonField(string $engine, RelatedRowField $field): string {
		$alias = $field->alias;
		$safe  = str_replace("'", "''", $field->name);

		if ($engine === RelatedRowExistsClause::ENGINE_POSTGRES) {
			return sprintf("%s.object ->> '%s'", $alias, $safe);
		}

		if ($engine === RelatedRowExistsClause::ENGINE_MARIADB) {
			// MariaDB reads a backslash as an escape inside a string literal.
			return sprintf("JSON_UNQUOTE(JSON_EXTRACT(%s.object, '$.%s'))", $alias, str_replace('\\', '\\\\', $safe));
		}

		throw new InvalidArgumentException(
			sprintf('No related-row SQL for engine \'%s\'.', $engine)
		);
	}//end jsonField()
}//end class
