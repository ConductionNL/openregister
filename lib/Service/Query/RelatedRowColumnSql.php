<?php

/**
 * RelatedRowColumnSql
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait;

/**
 * The SQL expressions a related-row clause reads a field with.
 *
 * Split out of {@see RelatedRowExistsClause}: a declared column quoted for the
 * engine, a JSON field read from the object blob, a metadata column such as
 * `uuid` or `deleted` in either storage, and a list field as a JSON value. Every
 * name is checked before it reaches SQL; an unknown storage or engine is refused.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowColumnSql {
	use MagicColumnNameTrait;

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
	 * The expression for one property, in whichever storage holds it.
	 *
	 * @param RelatedRowSqlTarget $target The engine and storage shape.
	 * @param RelatedRowField     $field  The row's alias and the property name.
	 *
	 * @return string The SQL expression.
	 *
	 * @throws InvalidArgumentException When the storage or engine is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function field(RelatedRowSqlTarget $target, RelatedRowField $field): string {
		if ($target->storage === RelatedRowExistsClause::STORAGE_COLUMNS) {
			return sprintf('%s.%s', $field->alias, $this->quoted(name: $this->sanitizeColumnName(name: $field->name), engine: $target->engine));
		}

		if ($target->storage === RelatedRowExistsClause::STORAGE_JSON) {
			return $this->jsonField(engine: $target->engine, field: $field);
		}

		throw new InvalidArgumentException(
			sprintf('No related-row SQL for storage \'%s\'.', $target->storage)
		);
	}//end field()

	/**
	 * The name of one metadata column, which differs between the two storages.
	 *
	 * The objects table calls them `uuid` and `deleted`; a magic table prefixes
	 * every metadata column with an underscore to keep them clear of the
	 * schema's own properties, which is exactly why a schema may legitimately
	 * have a property called `deleted` (one on this instance does).
	 *
	 * @param string $storage The storage shape.
	 * @param string $name    The bare metadata name.
	 *
	 * @return string The column name.
	 *
	 * @throws InvalidArgumentException When the storage is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function metadataColumn(string $storage, string $name): string {
		if ($storage === RelatedRowExistsClause::STORAGE_COLUMNS) {
			return '_' . $name;
		}

		if ($storage === RelatedRowExistsClause::STORAGE_JSON) {
			return $name;
		}

		throw new InvalidArgumentException(
			sprintf('No related-row SQL for storage \'%s\'.', $storage)
		);
	}//end metadataColumn()

	/**
	 * A list property as JSON (not text), in whichever storage holds it.
	 *
	 * @param RelatedRowSqlTarget $target The engine and storage shape.
	 * @param RelatedRowField     $field  The row's alias and the property name.
	 *
	 * @return string The SQL expression, yielding JSON.
	 *
	 * @throws InvalidArgumentException When the storage or engine is unknown.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function list(RelatedRowSqlTarget $target, RelatedRowField $field): string {
		if ($target->storage === RelatedRowExistsClause::STORAGE_COLUMNS) {
			return $this->field(target: $target, field: $field);
		}

		if ($target->storage !== RelatedRowExistsClause::STORAGE_JSON) {
			throw new InvalidArgumentException(
				sprintf('No related-row SQL for storage \'%s\'.', $target->storage)
			);
		}

		$safe = str_replace("'", "''", $field->name);
		if ($target->engine === RelatedRowExistsClause::ENGINE_POSTGRES) {
			return sprintf("%s.object -> '%s'", $field->alias, $safe);
		}

		return sprintf("JSON_EXTRACT(%s.object, '$.%s')", $field->alias, str_replace('\\', '\\\\', $safe));
	}//end list()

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
	public function quoted(string $name, string $engine): string {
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
	}//end quoted()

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
	 */
	private function jsonField(string $engine, RelatedRowField $field): string {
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
