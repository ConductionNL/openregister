<?php

/**
 * MagicColumnRetyper: move magic table columns off a JSON type that no longer fits.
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

use Psr\Log\LoggerInterface;

/**
 * Retype columns whose stored type no longer fits their property (PostgreSQL, and MySQL JSON).
 *
 * Both retypes leave a column as it is when the statement fails, and neither
 * reorders or truncates stored data.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicColumnRetyper {
	private const JSON_RETYPED = '[MagicMapper] Migrated object-typed column from JSONB to JSON for key-order preservation';

	private const JSON_TEXT_RETYPED = '[MagicMapper] Migrated object-typed column from JSON to checked text for key-order preservation';

	private const RELATION_RETYPED = '[MagicMapper] Retyped relation column from JSON to VARCHAR (it now holds a UUID reference)';

	private const TEXT_RETYPED = '[MagicMapper] Widened a VARCHAR column to TEXT, as its property now requires';

	private const UNTYPED_RETYPED = '[MagicMapper] Retyped an untyped property\'s text column to JSON, each old value kept as a JSON string';

	/**
	 * Live types of a length-bound string column, as information_schema names them on each platform.
	 *
	 * @var list<string>
	 */
	private const BOUNDED_STRING_TYPES = ['varchar', 'char', 'character varying', 'character'];

	/**
	 * Constructor.
	 *
	 * @param MagicDdlRunner  $ddl    Runs the statements.
	 * @param LoggerInterface $logger Receives the outcome.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function __construct(
		private readonly MagicDdlRunner $ddl,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Move object-typed columns to a type that keeps client key order (#1720).
	 *
	 * PostgreSQL JSONB hashes keys; plain JSON stores the document verbatim.
	 * MySQL JSON sorts object keys; checked text stores it verbatim. Either way
	 * the column keeps the order it already held, so only new writes keep the
	 * client's order. MariaDB JSON is text already.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function orderedJson(TableStructureSync $sync): array {
		if ($sync->orderedJsonAsText === true && $sync->isPostgres === false) {
			return $this->orderedJsonToText(sync: $sync);
		}

		if ($sync->isPostgres === false) {
			return [];
		}

		return $this->orderedJsonbToJson(sync: $sync);
	}//end orderedJson()

	/**
	 * On PostgreSQL, retype every ordered-JSON column still stored as jsonb to json.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 */
	private function orderedJsonbToJson(TableStructureSync $sync): array {
		$retyped = [];
		foreach ($sync->columns->storedAs(declaredType: 'json_ordered', liveTypes: ['jsonb']) as $columnName) {
			if ($this->retypeToJson(sync: $sync, columnName: $columnName) === true) {
				$retyped[] = $columnName;
				$this->logger->debug(message: self::JSON_RETYPED, context: ['columnName' => $columnName]);
			}
		}

		return $retyped;
	}//end orderedJsonbToJson()

	/**
	 * Move MySQL JSON columns of object-typed properties to checked text.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function orderedJsonToText(TableStructureSync $sync): array {
		$retyped = [];
		foreach ($sync->columns->storedAs(declaredType: 'json_ordered', liveTypes: ['json']) as $columnName) {
			if ($this->retypeToCheckedText(sync: $sync, columnName: $columnName) === true) {
				$retyped[] = $columnName;
				$this->logger->debug(message: self::JSON_TEXT_RETYPED, context: ['columnName' => $columnName]);
			}
		}

		return $retyped;
	}//end orderedJsonToText()

	/**
	 * Convert JSON columns that now hold a UUID reference to VARCHAR.
	 *
	 * Deliberately non-destructive: a column that still holds documents cannot
	 * become a 255-character reference without losing data, so the failure is
	 * logged rather than forced. `#>> '{}'` extracts a JSON scalar as text, so a
	 * column holding only UUID strings or nulls converts cleanly.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 *
	 * @spec exclude magic-table DDL sync
	 */
	public function relations(TableStructureSync $sync): array {
		if ($sync->isPostgres === false) {
			return [];
		}

		$retyped = [];
		foreach ($sync->columns->storedAs(declaredType: 'string', liveTypes: ['json', 'jsonb']) as $columnName) {
			if ($this->retypeToVarchar(sync: $sync, columnName: $columnName) === true) {
				$retyped[] = $columnName;
				$this->logger->debug(message: self::RELATION_RETYPED, context: ['tableName' => $sync->tableName, 'columnName' => $columnName]);
			}
		}

		return $retyped;
	}//end relations()

	/**
	 * Move a text column whose property is now declared JSON to JSON, keeping every value.
	 *
	 * An untyped property used to get a string column; it now gets a JSON column
	 * that holds each value's own JSON type. `to_json()` turns every old value into
	 * a JSON string, so a row written before reads back exactly as it did. Only on
	 * PostgreSQL. Only columns marked `untyped` are touched: an array or object column
	 * stored as text holds JSON documents, which to_json() would turn into strings.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function untypedJson(TableStructureSync $sync): array {
		if ($sync->isPostgres === false) {
			return [];
		}

		$retyped = [];
		foreach ($sync->columns->untypedStoredAs(liveTypes: array_merge(['text'], self::BOUNDED_STRING_TYPES)) as $columnName) {
			if ($this->retypeToJsonString(sync: $sync, columnName: $columnName) === true) {
				$retyped[] = $columnName;
				$this->logger->info(message: self::UNTYPED_RETYPED, context: ['tableName' => $sync->tableName, 'columnName' => $columnName]);
			}
		}

		return $retyped;
	}//end untypedJson()

	/**
	 * Retype one text column to JSON on PostgreSQL, each value becoming a JSON string.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private function retypeToJsonString(TableStructureSync $sync, string $columnName): bool {
		$column = (new MagicColumnSql(isPostgres: true))->quote(name: $columnName);

		return $this->ddl->attempt(
			sql: 'ALTER TABLE ' . $sync->tableNameQuoted . ' ALTER COLUMN ' . $column . ' TYPE JSON USING to_json(' . $column . ')',
			failure: new MagicDdlFailure(
				message: '[MagicMapper] Could not retype an untyped property\'s text column to JSON; its values keep the old read type',
				context: ['tableName' => $sync->tableName, 'columnName' => $columnName]
			)
		);
	}//end retypeToJsonString()

	/**
	 * Widen length-bound string columns whose property now needs TEXT.
	 *
	 * A property flagged `x-openregister-encrypted` stores an envelope longer than
	 * its declared maxLength, so a VARCHAR column made before the flag cannot hold
	 * it. Widening a string column to TEXT keeps every stored value as it is.
	 *
	 * @param TableStructureSync $sync The table sync.
	 *
	 * @return array<string> The column names retyped.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function text(TableStructureSync $sync): array {
		$retyped = [];
		foreach ($sync->columns->storedAs(declaredType: 'text', liveTypes: self::BOUNDED_STRING_TYPES) as $columnName) {
			if ($this->retypeToText(sync: $sync, columnName: $columnName) === true) {
				$retyped[] = $columnName;
				$this->logger->info(message: self::TEXT_RETYPED, context: ['tableName' => $sync->tableName, 'columnName' => $columnName]);
			}
		}

		return $retyped;
	}//end text()

	/**
	 * Retype one string column to TEXT, keeping its nullability on MySQL, where MODIFY restates the column.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private function retypeToText(TableStructureSync $sync, string $columnName): bool {
		return $this->ddl->attempt(
			sql: self::textSql(sync: $sync, columnName: $columnName),
			failure: new MagicDdlFailure(
				message: '[MagicMapper] Could not widen a VARCHAR column to TEXT; values longer than it are refused on save',
				context: ['tableName' => $sync->tableName, 'columnName' => $columnName]
			)
		);
	}//end retypeToText()

	/**
	 * The statement that retypes one column to TEXT: ALTER COLUMN on PostgreSQL, MODIFY with its nullability elsewhere.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return string
	 */
	private static function textSql(TableStructureSync $sync, string $columnName): string {
		$column = (new MagicColumnSql(isPostgres: $sync->isPostgres))->quote(name: $columnName);
		if ($sync->isPostgres === true) {
			return 'ALTER TABLE ' . $sync->tableNameQuoted . ' ALTER COLUMN ' . $column . ' TYPE TEXT';
		}

		return 'ALTER TABLE ' . $sync->tableNameQuoted . ' MODIFY ' . $column . ' TEXT' . self::nullability(sync: $sync, columnName: $columnName);
	}//end textSql()

	/**
	 * The column's current nullability, restated for MODIFY; a column not known as NOT NULL is NULL.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return string
	 */
	private static function nullability(TableStructureSync $sync, string $columnName): string {
		if (($sync->columns->current[$columnName]['nullable'] ?? true) === false) {
			return ' NOT NULL';
		}

		return ' NULL';
	}//end nullability()

	/**
	 * Retype one MySQL JSON column to text that must hold JSON, keeping its nullability.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return bool Whether the statement succeeded.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function retypeToCheckedText(TableStructureSync $sync, string $columnName): bool {
		$sql = $sync->columnSql();
		$nullability = ' NULL';
		if (($sync->columns->current[$columnName]['nullable'] ?? true) === false) {
			$nullability = ' NOT NULL';
		}

		return $this->ddl->attempt(
			sql: 'ALTER TABLE ' . $sync->tableNameQuoted . ' MODIFY ' . $sql->quote(name: $columnName) . ' '
				. $sql->type(type: 'json_ordered', column: []) . $nullability . $sql->check(type: 'json_ordered', name: $columnName),
			failure: new MagicDdlFailure(message: '[MagicMapper] Failed to migrate column from JSON to checked text', context: ['columnName' => $columnName])
		);
	}//end retypeToCheckedText()

	/**
	 * Retype one column to JSON.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private function retypeToJson(TableStructureSync $sync, string $columnName): bool {
		$column = (new MagicColumnSql(isPostgres: true))->quote(name: $columnName);

		return $this->ddl->attempt(
			sql: 'ALTER TABLE ' . $sync->tableNameQuoted . ' ALTER COLUMN ' . $column . ' TYPE JSON USING ' . $column . '::text::json',
			failure: new MagicDdlFailure(message: '[MagicMapper] Failed to migrate column from JSONB to JSON', context: ['columnName' => $columnName])
		);
	}//end retypeToJson()

	/**
	 * Retype one column to VARCHAR.
	 *
	 * @param TableStructureSync $sync       The table sync.
	 * @param string             $columnName The physical column.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private function retypeToVarchar(TableStructureSync $sync, string $columnName): bool {
		$column = (new MagicColumnSql(isPostgres: true))->quote(name: $columnName);

		return $this->ddl->attempt(
			sql: 'ALTER TABLE ' . $sync->tableNameQuoted . ' ALTER COLUMN ' . $column . ' TYPE VARCHAR(255) USING ' . $column . " #>> '{}'",
			failure: new MagicDdlFailure(
				message: '[MagicMapper] Could not retype relation column to VARCHAR; it still holds data '
					. 'that is not a UUID reference. Saves to this property will keep failing until '
					. 'the existing values are migrated.',
				context: ['tableName' => $sync->tableName, 'columnName' => $columnName]
			)
		);
	}//end retypeToVarchar()
}//end class
